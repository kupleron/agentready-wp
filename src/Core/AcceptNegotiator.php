<?php

declare(strict_types=1);

namespace AgentReady\WP\Core;

/**
 * RFC 9110 Accept header negotiator for Markdown representations.
 *
 * Returns true only when text/markdown is explicitly requested with q > 0
 * and is not outranked by text/html or application/xhtml+xml.
 * Wildcards (star/star, text/star) never trigger Markdown.
 */
final class AcceptNegotiator
{
    public static function prefersMarkdown(string $acceptHeader): bool
    {
        $header = trim($acceptHeader);
        if ($header === '') {
            return false;
        }

        $markdownQ = null;
        $markdownIndex = null;
        $htmlQ = null;
        $htmlIndex = null;

        $parts = self::splitOutsideQuotes($header, ',');
        foreach ($parts as $index => $part) {
            $parsed = self::parseMediaRange($part);
            if ($parsed === null) {
                continue;
            }

            [$type, $q] = $parsed;
            if ($type === 'text/markdown') {
                if ($markdownQ === null || $q > $markdownQ) {
                    $markdownQ = $q;
                    $markdownIndex = $index;
                }
            } elseif ($type === 'text/html' || $type === 'application/xhtml+xml') {
                if ($htmlQ === null || $q > $htmlQ || ($q === $htmlQ && $index < $htmlIndex)) {
                    $htmlQ = $q;
                    $htmlIndex = $index;
                }
            }
        }

        if ($markdownQ === null || $markdownQ <= 0.0) {
            return false;
        }

        if ($htmlQ === null) {
            return true;
        }

        if ($markdownQ > $htmlQ) {
            return true;
        }

        if ($markdownQ < $htmlQ) {
            return false;
        }

        return $markdownIndex < $htmlIndex;
    }

    /**
     * @return array{0: string, 1: float}|null
     */
    private static function parseMediaRange(string $raw): ?array
    {
        $segments = self::splitOutsideQuotes($raw, ';');
        $mediaType = strtolower(trim($segments[0]));
        if ($mediaType === '' || !str_contains($mediaType, '/')) {
            return null;
        }

        $q = 1.0;
        $count = count($segments);
        for ($i = 1; $i < $count; $i++) {
            $param = trim($segments[$i]);
            if ($param === '' || !str_contains($param, '=')) {
                continue;
            }

            [$name, $value] = explode('=', $param, 2);
            if (strtolower(trim($name)) !== 'q') {
                continue;
            }

            $qValue = trim($value, " \t\"");
            if (!preg_match('/^(?:0(?:\.\d{0,3})?|1(?:\.0{0,3})?)$/', $qValue)) {
                return null;
            }

            $q = (float) $qValue;
            break;
        }

        return [$mediaType, $q];
    }

    /**
     * @return non-empty-list<string>
     */
    private static function splitOutsideQuotes(string $value, string $delimiter): array
    {
        $parts = [];
        $start = 0;
        $inQuotes = false;
        $length = strlen($value);

        for ($index = 0; $index < $length; $index++) {
            $character = $value[$index];
            if ($inQuotes && $character === '\\') {
                $index++;
                continue;
            }
            if ($character === '"') {
                $inQuotes = !$inQuotes;
            } elseif (!$inQuotes && $character === $delimiter) {
                $parts[] = substr($value, $start, $index - $start);
                $start = $index + 1;
            }
        }

        $parts[] = substr($value, $start);

        return $parts;
    }
}
