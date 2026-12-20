<?php

declare(strict_types=1);

namespace AgentReady\WP\Core;

/**
 * Safely merges tokens into an HTTP Vary header value without clobbering existing tokens.
 */
final class VaryHeader
{
    public static function merge(string $existing, string $token = 'Accept'): string
    {
        $target = trim($token);
        $parts = array_filter(
            array_map('trim', explode(',', $existing)),
            static fn (string $part): bool => $part !== ''
        );

        foreach ($parts as $part) {
            if ($part === '*') {
                return '*';
            }
        }

        $tokens = [];
        $seen = [];
        foreach ($parts as $part) {
            $key = strtolower($part);
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $tokens[] = $part;
            }
        }

        if ($target !== '') {
            if ($target === '*') {
                return '*';
            }

            $targetKey = strtolower($target);
            if (!isset($seen[$targetKey])) {
                $tokens[] = $target;
            }
        }

        return implode(', ', $tokens);
    }
}
