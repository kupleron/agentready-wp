<?php

declare(strict_types=1);

namespace AgentReady\WP\Tests\Unit;

use AgentReady\WP\Core\UrlSafety;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UrlSafetyTest extends TestCase
{
    #[DataProvider('provideRelativeUrls')]
    public function testResolvesRelativeUrls(string $href, string $expectedPath): void
    {
        $baseUrl = 'https://example.com/parent/post?old=1#before';

        self::assertSame('https://example.com' . $expectedPath, UrlSafety::sanitizeUrl($href, $baseUrl));
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function provideRelativeUrls(): iterable
    {
        yield 'root-relative path retains empty segment' => ['/a//b', '/a//b'];
        yield 'relative path retains empty segment' => ['a//b', '/parent/a//b'];
        yield 'parent traversal removes one segment' => ['../a//b', '/a//b'];
        yield 'parent traversal can remove an empty segment' => ['a//../b', '/parent/a/b'];
        yield 'traversal stops at the root' => ['../../..', '/'];
        yield 'terminal dot retains the directory slash' => ['child/.', '/parent/child/'];
        yield 'terminal parent retains the directory slash' => ['child/..', '/parent/'];
        yield 'terminal parent retains the query and fragment' => ['child/..?new=1#after', '/parent/?new=1#after'];
        yield 'query only retains the base path' => ['?new=1#after', '/parent/post?new=1#after'];
        yield 'fragment only retains the base path and query' => ['#after', '/parent/post?old=1#after'];
    }
}
