<?php

declare(strict_types=1);

namespace AgentReady\WP\Core;

/**
 * Generates spec-compliant /llms.txt documents starting with a Markdown H1.
 */
final class LlmsGenerator
{
    /**
     * @param list<LlmsSection> $sections
     */
    public static function render(string $siteName, string $siteDescription, array $sections): string
    {
        $title = self::singleLine($siteName);
        if ($title === '') {
            $title = 'Website';
        }

        $blocks = ['# ' . UrlSafety::escapeMarkdownText($title)];

        $description = self::singleLine($siteDescription);
        if ($description !== '') {
            $blocks[] = '> ' . UrlSafety::escapeMarkdownText($description);
        }

        $seenUrls = [];
        foreach ($sections as $section) {
            $heading = self::singleLine($section->heading);
            if ($heading === '') {
                continue;
            }

            $lines = [];
            foreach ($section->entries as $entry) {
                $url = trim($entry->url);
                if (!UrlSafety::isHttpUrl($url) || isset($seenUrls[$url])) {
                    continue;
                }

                $seenUrls[$url] = true;
                $entryTitle = self::singleLine($entry->title);
                if ($entryTitle === '') {
                    $parsedPath = parse_url($url, PHP_URL_PATH);
                    $entryTitle = is_string($parsedPath) && $parsedPath !== '' ? $parsedPath : $url;
                }

                $line = '- [' . UrlSafety::escapeMarkdownText($entryTitle) . '](' . UrlSafety::escapeDestination($url) . ')';
                $entryDescription = self::singleLine($entry->description);
                if ($entryDescription !== '') {
                    $line .= ': ' . UrlSafety::escapeMarkdownText($entryDescription);
                }

                $lines[] = $line;
            }

            if ($lines !== []) {
                $blocks[] = '## ' . UrlSafety::escapeMarkdownText($heading) . "\n\n" . implode("\n", $lines);
            }
        }

        return implode("\n\n", $blocks) . "\n";
    }

    private static function singleLine(string $text): string
    {
        return trim((string) preg_replace('/[\t\n\f\r ]+/u', ' ', $text));
    }
}
