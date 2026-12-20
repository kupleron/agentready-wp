<?php

declare(strict_types=1);

namespace AgentReady\WP\Core;

/**
 * Builds discovery links, API catalogs, and OpenAPI documents for public read-only routes.
 */
final class ApiDiscovery
{
    /**
     * @return list<string>
     */
    public static function buildLinkHeaders(
        bool $exposeCatalog,
        bool $exposeOpenApi,
        ?string $catalogUrl = null,
        ?string $openApiUrl = null,
    ): array {
        $headers = [];
        $catalog = $catalogUrl ?? '/.well-known/api-catalog';
        $openApi = $openApiUrl ?? '/openapi.json';
        if ($exposeCatalog && self::canUseLinkTarget($catalog)) {
            $headers[] = '<' . $catalog . '>; rel="api-catalog"';
        }
        if ($exposeOpenApi && self::canUseLinkTarget($openApi)) {
            $headers[] = '<' . $openApi . '>; rel="service-desc"';
        }

        return $headers;
    }

    /**
     * @return array{linkset: list<array<string, mixed>>}
     */
    public static function buildApiCatalog(
        string $siteUrl,
        bool $includeOpenApi = false,
        bool $includeWooStoreApi = false,
        ?string $restUrl = null,
        ?string $openApiUrl = null,
        ?string $wooStoreApiUrl = null,
    ): array {
        $base = rtrim(trim($siteUrl), '/');
        $rest = $restUrl ?? $base . '/wp-json/';
        $openApi = $openApiUrl ?? $base . '/openapi.json';
        $wooStore = $wooStoreApiUrl ?? $base . '/wp-json/wc/store/v1/';
        if (!UrlSafety::isHttpUrl($rest)) {
            return ['linkset' => []];
        }

        $entry = [
            'anchor' => $rest,
            'service-doc' => [['href' => $rest, 'type' => 'application/json']],
        ];
        if ($includeOpenApi && UrlSafety::isHttpUrl($openApi)) {
            $entry['service-desc'] = [['href' => $openApi, 'type' => 'application/openapi+json']];
        }

        $linkset = [$entry];
        if ($includeWooStoreApi && UrlSafety::isHttpUrl($wooStore)) {
            $linkset[] = [
                'anchor' => $wooStore,
                'service-doc' => [['href' => $wooStore, 'type' => 'application/json']],
            ];
        }

        return ['linkset' => $linkset];
    }

    /**
     * @return array<string, mixed>
     */
    public static function buildOpenApi(
        string $siteName,
        string $siteDescription,
        string $siteUrl,
        string $version = '1.0.0',
        bool $includeWooStoreApi = false,
        ?string $restUrl = null,
    ): array {
        $base = rtrim(trim($siteUrl), '/');
        $title = trim($siteName) !== '' ? trim($siteName) : 'WordPress Site';
        $info = [
            'title' => $title . ' Public API',
            'version' => trim($version) !== '' ? trim($version) : '1.0.0',
        ];
        if (trim($siteDescription) !== '') {
            $info['description'] = trim($siteDescription);
        }

        $routes = [
            '/wp/v2/posts' => self::listOperation('List published posts', 'listPosts', 'Array of published WordPress posts'),
            '/wp/v2/pages' => self::listOperation('List published pages', 'listPages', 'Array of published WordPress pages'),
        ];
        if ($includeWooStoreApi) {
            $routes['/wc/store/v1/products'] = self::listOperation(
                'List public WooCommerce products',
                'listStoreProducts',
                'Array of public WooCommerce products',
            );
        }

        $paths = [];
        if ($restUrl === null) {
            foreach ($routes as $path => $route) {
                $paths['/wp-json' . $path] = ['get' => $route];
            }
        } elseif (UrlSafety::isHttpUrl($restUrl)) {
            $parts = parse_url($restUrl);
            if ($parts !== false && isset($parts['scheme'], $parts['host'])) {
                $base = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
                $path = $parts['path'] ?? '/';
                parse_str($parts['query'] ?? '', $query);
                if (isset($query['rest_route'])) {
                    $operation = self::listOperation('List public resources', 'listPublicResources', 'Array of public resources');
                    array_unshift($operation['parameters'], [
                        'name' => 'rest_route',
                        'in' => 'query',
                        'required' => true,
                        'schema' => ['type' => 'string', 'enum' => array_keys($routes)],
                    ]);
                    $paths[$path] = ['get' => $operation];
                } else {
                    $base .= rtrim($path, '/');
                    foreach ($routes as $routePath => $route) {
                        $paths[$routePath] = ['get' => $route];
                    }
                }
            }
        }

        return [
            'openapi' => '3.1.0',
            'info' => $info,
            'servers' => [
                ['url' => $base],
            ],
            'paths' => $paths === [] ? new \stdClass() : $paths,
        ];
    }

    private static function canUseLinkTarget(string $url): bool
    {
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return preg_match('/[\x00-\x20\x7f<>]/', $url) === 0;
        }

        return UrlSafety::isHttpUrl($url) && preg_match('/[\x00-\x1f\x7f]/', $url) === 0;
    }

    /**
     * @return array{summary: string, operationId: string, parameters: list<array<string, mixed>>, responses: array<int, array{description: string}>}
     */
    private static function listOperation(string $summary, string $operationId, string $description): array
    {
        return [
            'summary' => $summary,
            'operationId' => $operationId,
            'parameters' => [
                [
                    'name' => 'per_page',
                    'in' => 'query',
                    'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                ],
                [
                    'name' => 'page',
                    'in' => 'query',
                    'schema' => ['type' => 'integer', 'minimum' => 1],
                ],
            ],
            'responses' => [
                200 => ['description' => $description],
            ],
        ];
    }
}
