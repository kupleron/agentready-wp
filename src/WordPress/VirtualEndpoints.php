<?php

declare(strict_types=1);

namespace AgentReady\WP\WordPress;

use AgentReady\WP\Core\ApiDiscovery;
use AgentReady\WP\Core\LlmsEntry;
use AgentReady\WP\Core\LlmsGenerator;
use AgentReady\WP\Core\LlmsSection;
use AgentReady\WP\Core\UrlSafety;
use AgentReady\WP\WooCommerce\WooIntegration;

/**
 * Registers and serves virtual discovery endpoints (/llms.txt, /.well-known/api-catalog, /openapi.json).
 */
final class VirtualEndpoints
{
    public const QUERY_VAR = DiscoveryUrls::QUERY_VAR;
    public const LLMS_CACHE_KEY = 'agentready_llms_txt_v2';

    public function register(): void
    {
        add_filter('option_rewrite_rules', [self::class, 'withoutLegacyRules']);
        add_action('parse_request', [$this, 'dispatch'], 11, 0);

        add_action('save_post', [self::class, 'flushLlmsCache']);
        add_action('deleted_post', [self::class, 'flushLlmsCache']);
        add_action('trashed_post', [self::class, 'flushLlmsCache']);
        foreach ([
            Options::OPTION_NAME, 'blogname', 'blogdescription', 'home', 'siteurl',
            'permalink_structure', 'active_plugins', 'woocommerce_permalinks',
            'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id',
        ] as $option) {
            foreach (['add_option_', 'update_option_', 'delete_option_'] as $event) {
                add_action($event . $option, [self::class, 'flushLlmsCache']);
            }
        }
    }

    public static function activate(): void
    {
        self::flushLlmsCache();
        self::removeLegacyRules();
    }

    public static function deactivate(): void
    {
        self::flushLlmsCache();
        self::removeLegacyRules();
    }

    public static function flushLlmsCache(): void
    {
        delete_transient(self::LLMS_CACHE_KEY);
    }

    public static function withoutLegacyRules(mixed $rules): mixed
    {
        if (!is_array($rules)) {
            return $rules;
        }

        foreach (['^llms\.txt$' => 'llms', '^\.well-known/api-catalog$' => 'api-catalog', '^openapi\.json$' => 'openapi'] as $rule => $endpoint) {
            if (($rules[$rule] ?? null) === 'index.php?' . self::QUERY_VAR . '=' . $endpoint) {
                unset($rules[$rule]);
            }
        }

        return $rules;
    }

    private static function removeLegacyRules(): void
    {
        $filter = [self::class, 'withoutLegacyRules'];
        remove_filter('option_rewrite_rules', $filter);
        $stored = get_option('rewrite_rules');
        $clean = self::withoutLegacyRules($stored);
        if ($clean !== $stored) {
            update_option('rewrite_rules', $clean);
        }
    }

    public static function isEndpointRequest(): bool
    {
        return self::enabledEndpoint() !== null;
    }

    /**
     * @return list<string>
     */
    public static function discoveryLinks(): array
    {
        $settings = Options::get();
        if (!$settings['enable_api_discovery']) {
            return [];
        }

        return ApiDiscovery::buildLinkHeaders(
            true,
            $settings['enable_openapi'],
            self::endpointUrl('api-catalog'),
            self::endpointUrl('openapi'),
        );
    }

    /**
     * @param 'llms'|'api-catalog'|'openapi' $endpoint
     */
    private static function endpointUrl(string $endpoint): string
    {
        $structure = get_option('permalink_structure', '');
        return DiscoveryUrls::endpointUrl($endpoint, home_url('/'), is_string($structure) ? $structure : '');
    }

    /**
     * @return 'llms'|'api-catalog'|'openapi'|null
     */
    private static function enabledEndpoint(): ?string
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            return null;
        }

        $endpoint = DiscoveryUrls::matchEndpoint(wp_unslash($uri), home_url('/'));
        if ($endpoint === null) {
            return null;
        }

        $settings = Options::get();
        return match ($endpoint) {
            'llms' => $settings['enable_llms_txt'] ? $endpoint : null,
            'api-catalog' => $settings['enable_api_discovery'] ? $endpoint : null,
            'openapi' => $settings['enable_api_discovery'] && $settings['enable_openapi'] ? $endpoint : null,
        };
    }

    public function dispatch(): void
    {
        $endpoint = self::enabledEndpoint();
        switch ($endpoint) {
            case 'llms':
                $body = $this->getLlmsTxt(false);
                $this->sendResponse(200, 'text/plain; charset=utf-8', $body);
                return;

            case 'api-catalog':
                $settings = Options::get();
                $hasWoo = WooIntegration::available();
                $payload = ApiDiscovery::buildApiCatalog(
                    home_url('/'),
                    $settings['enable_openapi'],
                    $hasWoo,
                    rest_url('/'),
                    self::endpointUrl('openapi'),
                    $hasWoo ? rest_url('/wc/store/v1') : null,
                );
                $json = wp_json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $this->sendResponse(
                    200,
                    'application/linkset+json; profile="https://www.rfc-editor.org/info/rfc9727"',
                    is_string($json) ? $json . "\n" : '{}',
                );
                return;

            case 'openapi':
                $payload = ApiDiscovery::buildOpenApi(
                    ContentPolicy::text((string) get_bloginfo('name')),
                    ContentPolicy::text((string) get_bloginfo('description')),
                    home_url('/'),
                    '1.0.0',
                    WooIntegration::available(),
                    rest_url('/'),
                );
                $json = wp_json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $this->sendResponse(200, 'application/openapi+json; charset=utf-8', is_string($json) ? $json . "\n" : '{}');
                return;
        }
    }

    public function getLlmsTxt(bool $refresh = false): string
    {
        $settings = Options::get();
        $ttl = (int) apply_filters('agentready_cache_ttl', $settings['cache_ttl']);
        if (!$refresh && $ttl > 0) {
            $cached = get_transient(self::LLMS_CACHE_KEY);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $sections = $this->buildDefaultSections($settings['post_types'], $settings['llms_max_items_per_section']);

        /** @var mixed $filteredSections */
        $filteredSections = apply_filters('agentready_llms_sections', $sections);
        $validSections = [];
        if (is_array($filteredSections)) {
            foreach ($filteredSections as $section) {
                if ($section instanceof LlmsSection) {
                    $validSections[] = $section;
                }
            }
        }

        $output = LlmsGenerator::render(
            ContentPolicy::text((string) get_bloginfo('name')),
            ContentPolicy::text((string) get_bloginfo('description')),
            $validSections
        );

        /** @var string $output */
        $output = (string) apply_filters('agentready_llms_output', $output);

        if ($ttl > 0) {
            set_transient(self::LLMS_CACHE_KEY, $output, $ttl);
        }

        return $output;
    }

    /**
     * @param list<string> $postTypes
     * @return list<LlmsSection>
     */
    private function buildDefaultSections(array $postTypes, int $limit): array
    {
        $sections = [];

        foreach ($postTypes as $postType) {
            // Products are appended by WooIntegration with visibility filtering.
            if ($postType === 'product' && WooIntegration::available()) {
                continue;
            }

            $object = get_post_type_object($postType);
            if ($object === null || !$object->public) {
                continue;
            }

            $posts = get_posts([
                'post_type' => $postType,
                'post_status' => 'publish',
                'has_password' => false,
                'post__not_in' => $postType === 'page' ? WooIntegration::transactionalPageIds() : [],
                'posts_per_page' => $limit,
                'orderby' => $postType === 'page' ? 'menu_order title' : 'date',
                'order' => $postType === 'page' ? 'ASC' : 'DESC',
            ]);

            $entries = [];
            foreach ($posts as $post) {
                if (!ContentPolicy::isPublic($post, true)) {
                    continue;
                }
                $url = (string) get_permalink($post);
                if (!UrlSafety::isHttpUrl($url)) {
                    continue;
                }

                $excerpt = $post->post_excerpt !== ''
                    ? ContentPolicy::text(strip_shortcodes($post->post_excerpt))
                    : wp_trim_words(ContentPolicy::text(strip_shortcodes($post->post_content)), 24, '...');

                $entries[] = new LlmsEntry(
                    title: ContentPolicy::text(get_the_title($post)),
                    url: $url,
                    description: $excerpt,
                );
            }

            if ($entries !== []) {
                $heading = is_string($object->labels->name) && $object->labels->name !== ''
                    ? $object->labels->name
                    : ucfirst($postType);
                $sections[] = new LlmsSection($heading, $entries);
            }
        }

        return $sections;
    }

    private function sendResponse(int $status, string $contentType, string $body): void
    {
        if (!headers_sent()) {
            status_header($status);
            header('Content-Type: ' . $contentType);
            header('X-Content-Type-Options: nosniff');
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Structured text/JSON endpoint output.
            echo $body;
        }
        exit;
    }
}
