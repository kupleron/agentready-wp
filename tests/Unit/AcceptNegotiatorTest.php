<?php

declare(strict_types=1);

namespace AgentReady\WP\Tests\Unit;

use AgentReady\WP\Core\AcceptNegotiator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AcceptNegotiatorTest extends TestCase
{
    #[DataProvider('provideAcceptHeaders')]
    public function testPrefersMarkdown(string $header, bool $expected): void
    {
        self::assertSame($expected, AcceptNegotiator::prefersMarkdown($header));
    }

    /**
     * @return iterable<string, array{0: string, 1: bool}>
     */
    public static function provideAcceptHeaders(): iterable
    {
        yield 'empty' => ['', false];
        yield 'wildcard all' => ['*/*', false];
        yield 'wildcard text' => ['text/*', false];
        yield 'browser default' => ['text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', false];
        yield 'explicit markdown only' => ['text/markdown', true];
        yield 'markdown with charset param' => ['text/markdown; charset=utf-8', true];
        yield 'markdown case insensitive' => ['TEXT/MARKDOWN', true];
        yield 'markdown zero quality' => ['text/markdown;q=0', false];
        yield 'markdown higher q than html' => ['text/html;q=0.5, text/markdown;q=0.9', true];
        yield 'html higher q than markdown' => ['text/markdown;q=0.5, text/html;q=0.9', false];
        yield 'equal q markdown first' => ['text/markdown, text/html', true];
        yield 'equal q html first' => ['text/html, text/markdown', false];
        yield 'markdown with xhtml lower q' => ['application/xhtml+xml;q=0.7, text/markdown;q=0.8', true];
        yield 'invalid q value ignored' => ['text/markdown;q=1.5, text/html', false];
        yield 'wildcard fallback with zero markdown' => ['text/markdown;q=0, */*', false];
        yield 'markdown listed with lower fallback' => ['text/markdown;q=0.9, text/*;q=0.5, */*;q=0.1', true];
        yield 'comma in quoted parameter keeps the quality attached' => ['text/markdown;profile="draft,final";q=0, text/html;q=0.5', false];
        yield 'semicolon in quoted parameter keeps the actual quality' => ['text/markdown;profile="draft;q=0";q=0.8, text/html;q=0.5', true];
        yield 'escaped quote does not end a parameter' => ['text/markdown;profile="draft\",final";q=0, text/html;q=0.5', false];
        yield 'escaped backslash does not hide the closing quote' => ['text/markdown;profile="draft\\\\";q=0.8, text/html;q=0.5', true];
    }
}
