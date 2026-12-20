<?php

declare(strict_types=1);

namespace AgentReady\WP\Tests\Unit;

use AgentReady\WP\Core\LlmsEntry;
use AgentReady\WP\Core\LlmsGenerator;
use AgentReady\WP\Core\LlmsSection;
use PHPUnit\Framework\TestCase;

final class LlmsGeneratorTest extends TestCase
{
    public function testRendersValidLlmsTxtWithDeduplicationAndSchemeFiltering(): void
    {
        $sections = [
            new LlmsSection('Pages', [
                new LlmsEntry('Home', 'https://example.com/', 'Storefront home.'),
                new LlmsEntry('About', 'https://example.com/about/', 'About us.'),
                new LlmsEntry('Duplicate Home', 'https://example.com/', 'Should be skipped.'),
                new LlmsEntry('Bad Link', 'javascript:alert(1)', 'Should be skipped.'),
            ]),
            new LlmsSection('Products', [
                new LlmsEntry('Leather Satchel', 'https://example.com/product/leather-satchel/', 'Handcrafted bag.'),
            ]),
            new LlmsSection('Empty', []),
        ];

        $output = LlmsGenerator::render('Atlas Goods', 'Handmade leather goods from Marrakesh.', $sections);

        self::assertStringStartsWith("# Atlas Goods\n\n> Handmade leather goods from Marrakesh.\n\n## Pages\n\n", $output);
        self::assertStringContainsString('- [Home](https://example.com/): Storefront home.', $output);
        self::assertStringContainsString('- [About](https://example.com/about/): About us.', $output);
        self::assertStringContainsString('- [Leather Satchel](https://example.com/product/leather-satchel/): Handcrafted bag.', $output);
        self::assertStringNotContainsString('Duplicate Home', $output);
        self::assertStringNotContainsString('javascript:', $output);
        self::assertStringNotContainsString('## Empty', $output);
        self::assertStringEndsWith("\n", $output);
    }

    public function testUsesDefaultHeadingWhenSiteNameIsBlank(): void
    {
        $output = LlmsGenerator::render('   ', '', []);

        self::assertSame("# Website\n", $output);
    }
}
