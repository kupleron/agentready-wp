<?php

declare(strict_types=1);

namespace AgentReady\WP\WordPress;

/**
 * Builds and matches discovery routes relative to the WordPress home URL.
 */
final class DiscoveryUrls
{
    public const QUERY_VAR = 'agentready_endpoint';

    private const PATHS = [
        'llms' => '/llms.txt',
        'api-catalog' => '/.well-known/api-catalog',
        'openapi' => '/openapi.json',
    ];

    /**
     * @param key-of<self::PATHS> $endpoint
     */
    public static function endpointUrl(string $endpoint, string $homeUrl, string $permalinkStructure): string
    {
        $base = rtrim($homeUrl, '/');
        $structure = trim($permalinkStructure, '/');
        if ($structure === '' || $structure === 'index.php' || str_starts_with($structure, 'index.php/')) {
            return $base . '/index.php?' . self::QUERY_VAR . '=' . $endpoint;
        }

        return $base . self::PATHS[$endpoint];
    }

    /**
     * @return key-of<self::PATHS>|null
     */
    public static function matchEndpoint(string $requestUri, string $homeUrl): ?string
    {
        if (!str_starts_with($requestUri, '/') || str_starts_with($requestUri, '//')) {
            return null;
        }

        [$path, $query] = array_pad(explode('?', $requestUri, 2), 2, '');
        $homePath = parse_url($homeUrl, PHP_URL_PATH);
        $base = is_string($homePath) ? rtrim($homePath, '/') : '';
        foreach (self::PATHS as $endpoint => $suffix) {
            if ($path === $base . $suffix ||
                ($path === $base . '/index.php' && $query === self::QUERY_VAR . '=' . $endpoint)) {
                return $endpoint;
            }
        }

        return null;
    }
}
