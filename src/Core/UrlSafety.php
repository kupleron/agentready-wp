<?php

declare(strict_types=1);

namespace AgentReady\WP\Core;

/**
 * URL validation, relative resolution, and Markdown destination escaping.
 */
final class UrlSafety
{
    /**
     * @var list<string>
     */
    private const ALLOWED_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    public static function isHttpUrl(string $url): bool
    {
        $trimmed = trim($url);
        if ($trimmed === '' || preg_match('/[\s<>]/', $trimmed) === 1) {
            return false;
        }

        $parts = parse_url($trimmed);
        if ($parts === false) {
            return false;
        }

        $scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : '';
        if ($scheme !== 'http' && $scheme !== 'https') {
            return false;
        }

        if (!isset($parts['host']) || $parts['host'] === '') {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        return true;
    }

    public static function sanitizeUrl(?string $href, string $baseUrl): ?string
    {
        if ($href === null) {
            return null;
        }

        $trimmed = trim($href);
        if ($trimmed === '') {
            return null;
        }

        // Reject control characters and whitespace-only smuggling inside scheme.
        if (preg_match('/[\x00-\x1F\x7F]/', $trimmed) === 1) {
            return null;
        }

        $resolved = self::resolveUrl($trimmed, $baseUrl);
        if ($resolved === null) {
            return null;
        }

        $parts = parse_url($resolved);
        if ($parts === false || !isset($parts['scheme'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        if (!in_array($scheme, self::ALLOWED_SCHEMES, true)) {
            return null;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        if (($scheme === 'http' || $scheme === 'https') && (!isset($parts['host']) || $parts['host'] === '')) {
            return null;
        }

        return $resolved;
    }

    public static function escapeDestination(string $url): string
    {
        return (string) preg_replace_callback(
            '/[()<>\s\\\\]/u',
            static function (array $match): string {
                return match ($match[0]) {
                    '(' => '%28',
                    ')' => '%29',
                    default => rawurlencode($match[0]),
                };
            },
            $url
        );
    }

    public static function escapeMarkdownText(string $text): string
    {
        $escaped = (string) preg_replace('/&(?=(?:#[\da-fx]+|\w+);)/i', '&amp;', $text);

        return (string) preg_replace('/[\\\\`*_\\[\\]<>#~]/', '\\\\$0', $escaped);
    }

    private static function resolveUrl(string $href, string $baseUrl): ?string
    {
        // Explicit scheme present.
        if (preg_match('/^[a-z][a-z\d+.-]*:/i', $href) === 1) {
            return $href;
        }

        $base = parse_url(trim($baseUrl));
        if ($base === false || !isset($base['scheme'], $base['host'])) {
            return null;
        }

        $scheme = strtolower($base['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') {
            return null;
        }

        $origin = $scheme . '://' . $base['host'] . (isset($base['port']) ? ':' . $base['port'] : '');
        $basePath = $base['path'] ?? '/';

        if (str_starts_with($href, '//')) {
            return $scheme . ':' . $href;
        }

        if (str_starts_with($href, '#')) {
            $query = isset($base['query']) ? '?' . $base['query'] : '';

            return $origin . $basePath . $query . $href;
        }

        if (str_starts_with($href, '?')) {
            return $origin . $basePath . $href;
        }

        $fragment = '';
        $hashPos = strpos($href, '#');
        if ($hashPos !== false) {
            $fragment = substr($href, $hashPos);
            $href = substr($href, 0, $hashPos);
        }

        $query = '';
        $queryPos = strpos($href, '?');
        if ($queryPos !== false) {
            $query = substr($href, $queryPos);
            $href = substr($href, 0, $queryPos);
        }

        if (str_starts_with($href, '/')) {
            $path = $href;
        } else {
            $dir = str_contains($basePath, '/')
                ? substr($basePath, 0, (int) strrpos($basePath, '/') + 1)
                : '/';
            $path = $dir . $href;
        }

        return $origin . self::removeDotSegments($path) . $query . $fragment;
    }

    private static function removeDotSegments(string $path): string
    {
        $segments = explode('/', substr($path, 1));
        $output = [];
        $lastIndex = count($segments) - 1;

        foreach ($segments as $index => $segment) {
            if ($segment === '..') {
                array_pop($output);
            }

            if ($segment !== '.' && $segment !== '..') {
                $output[] = $segment;
            } elseif ($index === $lastIndex) {
                $output[] = '';
            }
        }

        return '/' . implode('/', $output);
    }
}
