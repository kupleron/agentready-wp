<?php

declare(strict_types=1);

namespace AgentReady\WP\Tests\Unit;

use AgentReady\WP\Core\HtmlToMarkdown;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class HtmlToMarkdownTest extends TestCase
{
    private HtmlToMarkdown $converter;

    protected function setUp(): void
    {
        $this->converter = new HtmlToMarkdown();
    }

    public function testPrefersMainAndOmitsNonContentElements(): void
    {
        $html = <<<'HTML'
        <!DOCTYPE html>
        <html lang="en">
        <head><title>Store Home</title></head>
        <body>
          <nav><a href="/nav">Skip Me</a></nav>
          <main>
            <h1>Welcome</h1>
            <p>Clean <strong>Markdown</strong> with <em>emphasis</em> and <del>old</del>.</p>
            <script>alert('nope')</script>
            <style>.x { color: red; }</style>
            <button>Click</button>
            <div hidden>Secret</div>
            <span aria-hidden="true">Decorative</span>
          </main>
          <footer>Footer text</footer>
        </body>
        </html>
        HTML;

        $md = $this->converter->convert($html, 'https://example.com/');

        self::assertStringContainsString('# Welcome', $md);
        self::assertStringContainsString('Clean **Markdown** with *emphasis* and ~~old~~.', $md);
        self::assertStringNotContainsString('Skip Me', $md);
        self::assertStringNotContainsString('alert(', $md);
        self::assertStringNotContainsString('Secret', $md);
        self::assertStringNotContainsString('Decorative', $md);
        self::assertStringNotContainsString('Footer text', $md);
    }

    public function testPreservesFrenchAndArabicUtf8(): void
    {
        $html = <<<'HTML'
        <!DOCTYPE html>
        <html lang="fr">
        <head><title>Atelier Marrakech</title></head>
        <body>
          <main>
            <h1>Développement Web &amp; E-commerce</h1>
            <p>Création de boutiques rapides et fiables.</p>
            <p lang="ar">متجر إلكتروني سريع وموثوق في مراكش.</p>
          </main>
        </body>
        </html>
        HTML;

        $md = $this->converter->convert($html, 'https://example.com/fr/');

        self::assertStringContainsString('Développement Web & E-commerce', $md);
        self::assertStringContainsString('Création de boutiques rapides et fiables.', $md);
        self::assertStringContainsString('متجر إلكتروني سريع وموثوق في مراكش.', $md);
    }

    public function testSanitizesUnsafeLinksAndResolvesRelativeUrls(): void
    {
        $html = <<<'HTML'
        <main>
          <p>
            <a href="/about/">About</a>
            <a href="javascript:alert(1)">Unsafe JS</a>
            <a href="data:text/html,<script>alert(1)</script>">Unsafe Data</a>
            <a href="https://user:pass@example.com/secret">With Creds</a>
          </p>
        </main>
        HTML;

        $md = $this->converter->convert($html, 'https://example.com/blog/post/');

        self::assertStringContainsString('[About](https://example.com/about/)', $md);
        self::assertStringContainsString('Unsafe JS', $md);
        self::assertStringNotContainsString('javascript:', $md);
        self::assertStringNotContainsString('data:text/html', $md);
        self::assertStringNotContainsString('user:pass@', $md);
    }

    public function testConvertsCodeBlocksListsAndTables(): void
    {
        $html = <<<'HTML'
        <main>
          <h1>Docs</h1>
          <p>Use <code>Vary: Accept</code> and <code>`tick`</code>.</p>
          <pre><code class="language-php">echo "hi";</code></pre>
          <ol start="3">
            <li>Third</li>
            <li>Fourth<ul><li>Nested</li></ul></li>
          </ol>
          <table>
            <thead><tr><th>Header</th><th>Value</th></tr></thead>
            <tbody><tr><td>Vary</td><td>Accept</td></tr></tbody>
          </table>
        </main>
        HTML;

        $md = $this->converter->convert($html, 'https://example.com/docs/');

        self::assertStringContainsString('`Vary: Accept`', $md);
        self::assertStringContainsString('`` `tick` ``', $md);
        self::assertStringContainsString("```php\necho \"hi\";\n```", $md);
        self::assertStringContainsString("3. Third\n4. Fourth\n\n   - Nested", $md);
        self::assertStringContainsString("| Header | Value |\n| --- | --- |\n| Vary | Accept |", $md);
    }

    public function testAddsFallbackTitleWhenNoHeadingExists(): void
    {
        $md = $this->converter->convert('<main><p>Just a paragraph.</p></main>', 'https://example.com/', 'Fallback Title');

        self::assertSame("# Fallback Title\n\nJust a paragraph.\n", $md);
    }

    public function testThrowsWhenNestingDepthExceedsLimit(): void
    {
        $converter = new HtmlToMarkdown(maxDepth: 64);
        $depth = 70;
        $html = '<main>' . str_repeat('<div>', $depth) . 'Deep' . str_repeat('</div>', $depth) . '</main>';

        $this->expectException(RuntimeException::class);
        $converter->convert($html, 'https://example.com/');
    }
}
