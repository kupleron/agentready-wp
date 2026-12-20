<?php

declare(strict_types=1);

namespace AgentReady\WP\WordPress;

use AgentReady\WP\Core\AcceptNegotiator;
use AgentReady\WP\Core\HtmlToMarkdown;
use AgentReady\WP\Core\UrlSafety;
use AgentReady\WP\Core\VaryHeader;
use WP_Post;

/**
 * Handles Vary: Accept headers, optional Link discovery headers, and Markdown content negotiation.
 */
final class MarkdownResponder
{
    public function __construct(
        private readonly HtmlToMarkdown $converter,
    ) {
    }

    public function register(): void
    {
        add_action('send_headers', [$this, 'sendNegotiationHeaders']);
        add_action('template_redirect', [$this, 'maybeServeMarkdown'], 1);
    }

    public function sendNegotiationHeaders(): void
    {
        if (headers_sent() || is_admin() || is_feed() || is_robots() || is_trackback()) {
            return;
        }

        if (VirtualEndpoints::isEndpointRequest()) {
            return;
        }

        $settings = Options::get();
        if ($settings['enable_markdown']) {
            $this->emitVaryAccept();
        }

        foreach (VirtualEndpoints::discoveryLinks() as $link) {
            header('Link: ' . $link, false);
        }
    }

    public function maybeServeMarkdown(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            return;
        }

        if (is_admin() || is_feed() || is_preview() || is_search() || is_404() || is_robots() || is_trackback()) {
            return;
        }

        if (headers_sent() || VirtualEndpoints::isEndpointRequest()) {
            return;
        }

        $settings = Options::get();
        if (!$settings['enable_markdown']) {
            return;
        }

        $accept = $this->getAcceptHeader();
        if (!AcceptNegotiator::prefersMarkdown($accept)) {
            return;
        }

        $post = null;
        if (is_singular()) {
            $post = get_queried_object();
            if (!$post instanceof WP_Post || !ContentPolicy::isPublic($post)) {
                return;
            }
            $allowed = in_array($post->post_type, $settings['post_types'], true);
        } else {
            $allowed = is_front_page() || is_home() || is_archive();
        }

        /** @var bool $allowed */
        $allowed = (bool) apply_filters('agentready_should_serve_markdown', $allowed, $post);
        if (!$allowed) {
            return;
        }

        $markdown = $this->renderCurrentRequest($post, $settings['post_types']);
        if (trim($markdown) === '') {
            return;
        }

        $canonical = $this->resolveCanonicalUrl($post);

        if (!headers_sent()) {
            status_header(200);
            header('Content-Type: text/markdown; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            $this->emitVaryAccept();

            if ($canonical !== '' && UrlSafety::isHttpUrl($canonical)) {
                header('Link: <' . $canonical . '>; rel="canonical"', false);
            }
        }

        if ($method !== 'HEAD') {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text Markdown response.
            echo $markdown;
        }
        exit;
    }

    public function renderPost(WP_Post $post): string
    {
        $custom = apply_filters('agentready_render_post_markdown', null, $post);
        if (is_string($custom) && trim($custom) !== '') {
            /** @var string $filtered */
            $filtered = (string) apply_filters('agentready_markdown_document', $custom, $post);

            return $filtered;
        }

        $url = (string) get_permalink($post);
        if ($url === '') {
            $url = home_url('/');
        }
        $title = ContentPolicy::text(get_the_title($post));
        $content = (string) apply_filters('the_content', $post->post_content);
        $html = '<!DOCTYPE html><html><head><title>' . esc_html($title) . '</title></head><body><main><h1>'
            . esc_html($title) . '</h1>' . $content . '</main></body></html>';

        $markdown = $this->converter->convert($html, $url, $title);

        /** @var string $filtered */
        $filtered = (string) apply_filters('agentready_markdown_document', $markdown, $post);

        return $filtered;
    }

    /** @param list<string> $types */
    private function renderCurrentRequest(?WP_Post $post, array $types): string
    {
        if ($post !== null) {
            return $this->renderPost($post);
        }

        if (is_front_page() || is_home()) {
            $name = ContentPolicy::text((string) get_bloginfo('name'));
            $description = ContentPolicy::text((string) get_bloginfo('description'));
            $lines = ['# ' . UrlSafety::escapeMarkdownText(trim($name) !== '' ? $name : 'Website')];
            if (trim($description) !== '') {
                $lines[] = '> ' . UrlSafety::escapeMarkdownText(trim($description));
            }
            $posts = $types === [] ? [] : get_posts([
                'post_type' => $types,
                'post_status' => 'publish',
                'posts_per_page' => 10,
                'has_password' => false,
                'orderby' => 'date',
                'order' => 'DESC',
            ]);
            $entries = $this->listing($posts, $types);
            if ($entries !== '') {
                $lines[] = "## Recent content\n\n" . $entries;
            }

            return implode("\n\n", $lines) . "\n";
        }

        if (!is_archive()) {
            return '';
        }

        // Reading the query directly leaves the main loop and global post intact.
        global $wp_query;
        $entries = $this->listing($wp_query->posts, $types);
        if ($entries === '') {
            return '';
        }
        $title = ContentPolicy::text((string) get_the_archive_title());
        $description = ContentPolicy::text((string) get_the_archive_description());
        $lines = ['# ' . UrlSafety::escapeMarkdownText($title !== '' ? $title : 'Archive')];
        if (trim($description) !== '') {
            $lines[] = '> ' . UrlSafety::escapeMarkdownText(trim($description));
        }
        $lines[] = $entries;

        return implode("\n\n", $lines) . "\n";
    }

    /**
     * @param iterable<mixed> $posts
     * @param list<string> $types
     */
    private function listing(iterable $posts, array $types): string
    {
        $entries = [];
        foreach ($posts as $item) {
            if (!$item instanceof WP_Post || !ContentPolicy::includes($item, $types, true)) {
                continue;
            }
            $link = (string) get_permalink($item);
            if (UrlSafety::isHttpUrl($link)) {
                $title = ContentPolicy::text(get_the_title($item));
                $entries[] = '- [' . UrlSafety::escapeMarkdownText($title) . '](' . UrlSafety::escapeDestination($link) . ')';
            }
        }

        return implode("\n", $entries);
    }

    private function resolveCanonicalUrl(?WP_Post $post): string
    {
        if ($post !== null) {
            return (string) wp_get_canonical_url($post);
        }
        if (is_front_page()) {
            return home_url('/');
        }
        if (is_home()) {
            $page = (int) get_option('page_for_posts');

            return $page > 0 ? (string) get_permalink($page) : home_url('/');
        }

        $object = get_queried_object();
        if ($object instanceof \WP_Term) {
            $url = get_term_link($object);
            return is_string($url) ? $url : '';
        }
        if ($object instanceof \WP_Post_Type) {
            return (string) get_post_type_archive_link($object->name);
        }
        if ($object instanceof \WP_User) {
            return get_author_posts_url($object->ID);
        }
        if (is_date()) {
            $year = (int) get_query_var('year');
            $month = (int) get_query_var('monthnum');
            $day = (int) get_query_var('day');
            if ($year && $month && $day) {
                return get_day_link($year, $month, $day);
            }
            if ($year && $month) {
                return get_month_link($year, $month);
            }
            if ($year) {
                return get_year_link($year);
            }
        }

        // A missing canonical is preferable to linking to an unrelated post.
        return '';
    }

    private function emitVaryAccept(): void
    {
        $existing = '';
        foreach (headers_list() as $header) {
            if (stripos($header, 'Vary:') === 0) {
                $value = trim(substr($header, 5));
                $existing = $existing === '' ? $value : $existing . ', ' . $value;
            }
        }

        header_remove('Vary');
        header('Vary: ' . VaryHeader::merge($existing, 'Accept'));
    }

    private function getAcceptHeader(): string
    {
        if (!isset($_SERVER['HTTP_ACCEPT']) || !is_string($_SERVER['HTTP_ACCEPT'])) {
            return '';
        }

        // Pass the original media ranges to the parser, including quoted parameters.
        return wp_unslash($_SERVER['HTTP_ACCEPT']);
    }
}
