<?php

declare(strict_types=1);

namespace AgentReady\WP\Core;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use RuntimeException;

/**
 * Pure-PHP DOM-based HTML to Markdown converter mirroring AgentReady CLI rules.
 */
final class HtmlToMarkdown
{
    private const MAX_DEPTH = 256;

    public function __construct(
        private readonly int $maxDepth = self::MAX_DEPTH,
    ) {
    }

    /**
     * @var array<string, true>
     */
    private const OMITTED_TAGS = [
        'button' => true,
        'canvas' => true,
        'form' => true,
        'iframe' => true,
        'input' => true,
        'nav' => true,
        'noscript' => true,
        'script' => true,
        'select' => true,
        'style' => true,
        'svg' => true,
        'template' => true,
        'textarea' => true,
    ];

    /**
     * @var array<string, true>
     */
    private const CONTAINER_TAGS = [
        'address' => true,
        'article' => true,
        'aside' => true,
        'body' => true,
        'dd' => true,
        'details' => true,
        'dialog' => true,
        'div' => true,
        'dl' => true,
        'dt' => true,
        'figcaption' => true,
        'figure' => true,
        'footer' => true,
        'header' => true,
        'hgroup' => true,
        'li' => true,
        'main' => true,
        'section' => true,
        'summary' => true,
        'table' => true,
        'tbody' => true,
        'td' => true,
        'tfoot' => true,
        'th' => true,
        'thead' => true,
        'tr' => true,
    ];

    /**
     * @var array<string, string>
     */
    private const EMPHASIS_MARKERS = [
        'b' => '**',
        'strong' => '**',
        'em' => '*',
        'i' => '*',
        's' => '~~',
        'del' => '~~',
    ];

    public function convert(string $html, string $baseUrl, ?string $fallbackTitle = null): string
    {
        $trimmed = trim($html);
        if ($trimmed === '') {
            $title = $this->singleLine($fallbackTitle ?? '');

            return $title !== '' ? '# ' . UrlSafety::escapeMarkdownText($title) . "\n" : '';
        }

        $doc = $this->loadDocument($trimmed);
        $head = $this->firstVisibleElement($doc, 'head');
        $docTitle = '';
        $linkBase = $baseUrl;

        if ($head !== null) {
            $titleNode = $this->firstVisibleElement($head, 'title');
            if ($titleNode !== null) {
                $docTitle = $this->singleLine($this->plainText($titleNode));
            }

            $baseNode = $this->firstVisibleElement($head, 'base');
            if ($baseNode !== null && $baseNode->hasAttribute('href')) {
                $resolvedBase = UrlSafety::sanitizeUrl($baseNode->getAttribute('href'), $baseUrl);
                if ($resolvedBase !== null && UrlSafety::isHttpUrl($resolvedBase)) {
                    $linkBase = $resolvedBase;
                }
            }
        }

        $contentRoot = $this->firstVisibleElement($doc, 'main')
            ?? $this->firstVisibleElement($doc, 'article')
            ?? $this->firstVisibleElement($doc, 'body')
            ?? $doc->documentElement;

        if ($contentRoot === null) {
            return '';
        }

        $hasHeading = $this->containsHeading($contentRoot);
        $body = $this->renderBlocks($contentRoot, $linkBase, 0, null, null);

        $title = $docTitle !== '' ? $docTitle : $this->singleLine($fallbackTitle ?? '');
        if ($title === '' && !$hasHeading) {
            $firstH1 = $this->firstVisibleElement($contentRoot, 'h1');
            if ($firstH1 !== null) {
                $title = $this->singleLine($this->plainText($firstH1));
            }
        }

        $parts = [];
        if (!$hasHeading && $title !== '') {
            $parts[] = '# ' . UrlSafety::escapeMarkdownText($title);
        }
        if ($body !== '') {
            $parts[] = $body;
        }

        $output = implode("\n\n", $parts);

        return $output !== '' ? $output . "\n" : '';
    }

    /**
     * Converts an HTML snippet (such as a post body or product description) without adding a fallback heading.
     */
    public function convertFragment(string $html, string $baseUrl): string
    {
        $trimmed = trim($html);
        if ($trimmed === '') {
            return '';
        }

        $wrapped = '<!DOCTYPE html><html><body><div>' . $trimmed . '</div></body></html>';
        $doc = $this->loadDocument($wrapped);
        $body = $this->firstVisibleElement($doc, 'body');
        if ($body === null) {
            return '';
        }

        $rendered = $this->renderBlocks($body, $baseUrl, 0, null, null);

        return $rendered !== '' ? $rendered . "\n" : '';
    }

    private function loadDocument(string $html): DOMDocument
    {
        $clean = (string) preg_replace('/^\xEF\xBB\xBF/', '', $html);
        $doc = new DOMDocument('1.0', 'UTF-8');

        $previous = libxml_use_internal_errors(true);
        try {
            $doc->loadHTML('<?xml encoding="utf-8" ?>' . $clean, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $doc;
    }

    private function renderBlocks(
        DOMNode $container,
        string $baseUrl,
        int $depth,
        ?DOMElement $blockLinkTarget,
        ?string $blockLinkUrl,
    ): string {
        $this->assertDepth($depth);

        $parts = [];
        $paragraph = '';

        $flush = function () use (&$parts, &$paragraph): void {
            $text = trim($paragraph);
            if ($text !== '') {
                $escaped = (string) preg_replace('/^([#+>=-])(?=\s|$)/m', '\\\\$1', $text);
                $escaped = (string) preg_replace('/^(\d{1,9})([.)])(?=\s|$)/m', '$1\\\\$2', $escaped);
                $escaped = (string) preg_replace('/^(-{3,}|={3,})$/m', '\\\\$1', $escaped);
                $parts[] = $escaped;
            }
            $paragraph = '';
        };

        foreach ($container->childNodes as $node) {
            if ($node instanceof DOMElement && $this->isOmitted($node)) {
                continue;
            }

            if ($node instanceof DOMElement) {
                $tag = strtolower($node->tagName);
                if ($this->isBlockTag($tag) || $this->headingLevel($tag) !== null) {
                    $flush();
                    $rendered = $this->renderBlock($node, $baseUrl, $depth, $blockLinkTarget, $blockLinkUrl);
                    if ($rendered !== '') {
                        $parts[] = $rendered;
                    }
                    continue;
                }

                if ($tag === 'a') {
                    $label = $this->firstDescendantMatching($node, fn (string $t): bool => $this->headingLevel($t) !== null)
                        ?? $this->firstDescendantMatching($node, static fn (string $t): bool => $t === 'p');
                    if ($label !== null) {
                        $flush();
                        $url = $node->hasAttribute('href') ? UrlSafety::sanitizeUrl($node->getAttribute('href'), $baseUrl) : null;
                        $rendered = $this->renderBlocks(
                            $node,
                            $baseUrl,
                            $depth + 1,
                            $url !== null ? $label : null,
                            $url
                        );
                        if ($rendered !== '') {
                            $parts[] = $rendered;
                        }
                        continue;
                    }
                }
            }

            $paragraph .= $this->renderInline($node, $baseUrl, $depth);
        }

        $flush();

        return implode("\n\n", $parts);
    }

    private function renderBlock(
        DOMElement $node,
        string $baseUrl,
        int $depth,
        ?DOMElement $blockLinkTarget,
        ?string $blockLinkUrl,
    ): string {
        $this->assertDepth($depth);
        $tag = strtolower($node->tagName);

        $level = $this->headingLevel($tag);
        if ($level !== null) {
            $title = $this->singleLine($this->renderInlineChildren($node, $baseUrl, $depth));
            if ($title === '') {
                return '';
            }
            if ($blockLinkTarget !== null && $blockLinkUrl !== null && $node->isSameNode($blockLinkTarget)) {
                $title = $this->formatLink($title, $blockLinkUrl);
            }

            return str_repeat('#', $level) . ' ' . $title;
        }

        if ($tag === 'hr') {
            return '---';
        }

        if ($tag === 'pre') {
            $text = $this->plainText($node);
            $fence = $this->backticks($text, 3);
            $language = '';
            foreach ($node->childNodes as $child) {
                if ($child instanceof DOMElement && strtolower($child->tagName) === 'code') {
                    if (preg_match('/(?:^|\s)language-([\w+#.-]+)/', $child->getAttribute('class'), $matches) === 1) {
                        $language = $matches[1];
                    }
                    break;
                }
            }
            $suffix = str_ends_with($text, "\n") ? '' : "\n";

            return $fence . $language . "\n" . $text . $suffix . $fence;
        }

        if ($tag === 'ul' || $tag === 'ol') {
            return $this->renderList($node, $baseUrl, $depth, $blockLinkTarget, $blockLinkUrl);
        }

        if ($tag === 'table') {
            return $this->renderTable($node, $baseUrl, $depth);
        }

        $content = $this->renderBlocks($node, $baseUrl, $depth + 1, $blockLinkTarget, $blockLinkUrl);
        if ($content !== '' && $blockLinkTarget !== null && $blockLinkUrl !== null && $node->isSameNode($blockLinkTarget)) {
            return $this->formatLink($this->singleLine($content), $blockLinkUrl);
        }

        if ($tag === 'blockquote' && $content !== '') {
            $lines = explode("\n", $content);
            $quoted = array_map(static fn (string $line): string => $line !== '' ? '> ' . $line : '>', $lines);

            return implode("\n", $quoted);
        }

        return $content;
    }

    private function renderList(
        DOMElement $listNode,
        string $baseUrl,
        int $depth,
        ?DOMElement $blockLinkTarget,
        ?string $blockLinkUrl,
    ): string {
        $numbered = strtolower($listNode->tagName) === 'ol';
        $startAttr = trim($listNode->getAttribute('start'));
        $ordinal = preg_match('/^\d{1,9}$/', $startAttr) === 1 ? (int) $startAttr : 1;

        $renderedItems = [];
        foreach ($listNode->childNodes as $child) {
            if (!$child instanceof DOMElement || strtolower($child->tagName) !== 'li' || $this->isOmitted($child)) {
                continue;
            }

            $marker = $numbered ? ($ordinal++ . '. ') : '- ';
            $indent = str_repeat(' ', strlen($marker));
            $output = $this->renderBlocks($child, $baseUrl, $depth + 1, $blockLinkTarget, $blockLinkUrl);
            if ($output === '') {
                continue;
            }

            $startsWithList = false;
            foreach ($child->childNodes as $grandChild) {
                if ($grandChild instanceof DOMElement && !$this->isOmitted($grandChild)) {
                    $gt = strtolower($grandChild->tagName);
                    $startsWithList = $gt === 'ul' || $gt === 'ol';
                    break;
                }
                if ($grandChild instanceof DOMText && trim($grandChild->nodeValue ?? '') !== '') {
                    break;
                }
            }

            $indented = (string) preg_replace('/\n([^\n])/', "\n" . $indent . '$1', $output);
            $renderedItems[] = ($startsWithList ? rtrim($marker) . "\n" . $indent : $marker) . $indented;
        }

        return implode("\n", $renderedItems);
    }

    private function renderTable(DOMElement $table, string $baseUrl, int $depth): string
    {
        $rows = [];
        foreach ($table->childNodes as $child) {
            if (!$child instanceof DOMElement || $this->isOmitted($child)) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if ($tag === 'tr') {
                $rows[] = $this->extractRowCells($child, $baseUrl, $depth);
            } elseif ($tag === 'thead' || $tag === 'tbody' || $tag === 'tfoot') {
                foreach ($child->childNodes as $rowNode) {
                    if ($rowNode instanceof DOMElement && strtolower($rowNode->tagName) === 'tr' && !$this->isOmitted($rowNode)) {
                        $rows[] = $this->extractRowCells($rowNode, $baseUrl, $depth);
                    }
                }
            }
        }

        $rows = array_values(array_filter($rows, static fn (array $cells): bool => $cells !== []));
        if ($rows === []) {
            return '';
        }

        $colCount = 0;
        foreach ($rows as $row) {
            $colCount = max($colCount, count($row));
        }

        $lines = [];
        foreach ($rows as $rowIndex => $row) {
            $padded = array_pad($row, $colCount, '');
            $lines[] = '| ' . implode(' | ', $padded) . ' |';
            if ($rowIndex === 0) {
                $lines[] = '| ' . implode(' | ', array_fill(0, $colCount, '---')) . ' |';
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @return list<string>
     */
    private function extractRowCells(DOMElement $row, string $baseUrl, int $depth): array
    {
        $cells = [];
        foreach ($row->childNodes as $cell) {
            if (!$cell instanceof DOMElement || $this->isOmitted($cell)) {
                continue;
            }
            $tag = strtolower($cell->tagName);
            if ($tag !== 'td' && $tag !== 'th') {
                continue;
            }
            $text = $this->singleLine($this->renderInlineChildren($cell, $baseUrl, $depth + 1));
            $cells[] = str_replace('|', '\\|', $text);
        }

        return $cells;
    }

    private function renderInlineChildren(DOMNode $node, string $baseUrl, int $depth): string
    {
        $output = '';
        foreach ($node->childNodes as $child) {
            $output .= $this->renderInline($child, $baseUrl, $depth + 1);
        }

        return $output;
    }

    private function renderInline(DOMNode $node, string $baseUrl, int $depth): string
    {
        $this->assertDepth($depth);

        if ($node instanceof DOMText) {
            $collapsed = (string) preg_replace('/[\t\n\f\r ]+/u', ' ', $node->nodeValue ?? '');

            return UrlSafety::escapeMarkdownText($collapsed);
        }

        if (!$node instanceof DOMElement || $this->isOmitted($node)) {
            return '';
        }

        $tag = strtolower($node->tagName);

        if ($tag === 'br') {
            return "  \n";
        }

        if ($tag === 'code') {
            $code = str_replace("\n", ' ', $this->plainText($node));
            if ($code === '') {
                return '';
            }
            $fence = $this->backticks($code, 1);
            $needsPadding = trim($code) !== '' && (str_starts_with($code, ' ') || str_starts_with($code, '`') || str_ends_with($code, ' ') || str_ends_with($code, '`'));
            $padding = $needsPadding ? ' ' : '';

            return $fence . $padding . $code . $padding . $fence;
        }

        if ($tag === 'img') {
            $alt = UrlSafety::escapeMarkdownText($this->singleLine($node->getAttribute('alt')));
            $src = $node->hasAttribute('src') ? UrlSafety::sanitizeUrl($node->getAttribute('src'), $baseUrl) : null;

            return ($alt !== '' && $src !== null)
                ? '![' . $alt . '](' . UrlSafety::escapeDestination($src) . ')'
                : $alt;
        }

        $content = $this->renderInlineChildren($node, $baseUrl, $depth);
        if (trim($content) === '') {
            return $content;
        }

        if (isset(self::EMPHASIS_MARKERS[$tag])) {
            $marker = self::EMPHASIS_MARKERS[$tag];

            return (string) preg_replace('/^(\s*)([\s\S]*?\S)(\s*)$/u', '$1' . $marker . '$2' . $marker . '$3', $content);
        }

        if ($tag === 'a') {
            $url = $node->hasAttribute('href') ? UrlSafety::sanitizeUrl($node->getAttribute('href'), $baseUrl) : null;
            if ($url === null) {
                return $content;
            }

            return (string) preg_replace_callback(
                '/^(\s*)([\s\S]*?\S)(\s*)$/u',
                fn (array $matches): string => $matches[1] . $this->formatLink($this->singleLine($matches[2]), $url) . $matches[3],
                $content
            );
        }

        return $content;
    }

    private function formatLink(string $label, string $url): string
    {
        return '[' . $label . '](' . UrlSafety::escapeDestination($url) . ')';
    }

    private function backticks(string $text, int $minimum): string
    {
        $length = $minimum;
        if (preg_match_all('/`+/', $text, $matches) > 0) {
            foreach ($matches[0] as $run) {
                $length = max($length, strlen($run) + 1);
            }
        }

        return str_repeat('`', $length);
    }

    private function isOmitted(DOMElement $element): bool
    {
        $tag = strtolower($element->tagName);
        if (isset(self::OMITTED_TAGS[$tag])) {
            return true;
        }

        if ($element->hasAttribute('hidden')) {
            return true;
        }

        return strtolower(trim($element->getAttribute('aria-hidden'))) === 'true';
    }

    private function isBlockTag(string $tag): bool
    {
        return isset(self::CONTAINER_TAGS[$tag])
            || $tag === 'blockquote'
            || $tag === 'hr'
            || $tag === 'ol'
            || $tag === 'p'
            || $tag === 'pre'
            || $tag === 'ul';
    }

    private function headingLevel(string $tag): ?int
    {
        if (preg_match('/^h([1-6])$/', $tag, $matches) === 1) {
            return (int) $matches[1];
        }

        return null;
    }

    private function firstVisibleElement(DOMNode $root, string $targetTag): ?DOMElement
    {
        $target = strtolower($targetTag);
        $stack = [$root];

        while ($stack !== []) {
            $node = array_pop($stack);
            if ($node instanceof DOMElement) {
                if ($this->isOmitted($node)) {
                    continue;
                }
                if (strtolower($node->tagName) === $target) {
                    return $node;
                }
            }

            $children = [];
            foreach ($node->childNodes as $child) {
                $children[] = $child;
            }
            for ($i = count($children) - 1; $i >= 0; $i--) {
                $stack[] = $children[$i];
            }
        }

        return null;
    }

    /**
     * @param callable(string): bool $predicate
     */
    private function firstDescendantMatching(DOMNode $root, callable $predicate): ?DOMElement
    {
        $stack = [];
        foreach ($root->childNodes as $child) {
            $stack[] = $child;
        }
        $stack = array_reverse($stack);

        while ($stack !== []) {
            $node = array_pop($stack);
            if ($node instanceof DOMElement) {
                if ($this->isOmitted($node)) {
                    continue;
                }
                if ($predicate(strtolower($node->tagName))) {
                    return $node;
                }
            }

            $children = [];
            foreach ($node->childNodes as $child) {
                $children[] = $child;
            }
            for ($i = count($children) - 1; $i >= 0; $i--) {
                $stack[] = $children[$i];
            }
        }

        return null;
    }

    private function containsHeading(DOMNode $root): bool
    {
        return $this->firstDescendantMatching($root, fn (string $tag): bool => $this->headingLevel($tag) !== null) !== null;
    }

    private function plainText(DOMNode $root): string
    {
        $parts = [];
        $stack = [$root];

        while ($stack !== []) {
            $node = array_pop($stack);
            if ($node instanceof DOMText) {
                $parts[] = $node->nodeValue ?? '';
                continue;
            }

            if ($node instanceof DOMElement) {
                if ($this->isOmitted($node)) {
                    continue;
                }
                if (strtolower($node->tagName) === 'br') {
                    $parts[] = "\n";
                    continue;
                }
            }

            $children = [];
            foreach ($node->childNodes as $child) {
                $children[] = $child;
            }
            for ($i = count($children) - 1; $i >= 0; $i--) {
                $stack[] = $children[$i];
            }
        }

        return implode('', $parts);
    }

    private function singleLine(string $text): string
    {
        return trim((string) preg_replace('/[\t\n\f\r ]+/u', ' ', $text));
    }

    private function assertDepth(int $depth): void
    {
        if ($depth > $this->maxDepth) {
            throw new RuntimeException('HTML exceeds the supported nesting depth of ' . $this->maxDepth . ' elements.');
        }
    }
}
