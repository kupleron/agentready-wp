<?php

declare(strict_types=1);

namespace AgentReady\WP\Tests\Unit;

use AgentReady\WP\Core\ProductData;
use AgentReady\WP\Core\ProductMarkdown;
use PHPUnit\Framework\TestCase;

final class ProductMarkdownTest extends TestCase
{
    public function testRendersStructuredWooCommerceProductMarkdown(): void
    {
        $product = new ProductData(
            name: 'Leather Satchel',
            url: 'https://example.com/product/leather-satchel/',
            sku: 'SAT-001',
            priceText: '$129.00',
            regularPriceText: '$159.00',
            isOnSale: true,
            stockStatus: 'instock',
            categories: ['Bags', 'Travel'],
            attributes: [
                'Material' => 'Full-grain leather',
                'Color' => 'Cognac',
            ],
            shortDescriptionHtml: '<p>Compact daily satchel crafted in <strong>Marrakesh</strong>.</p>',
            descriptionHtml: '<p>Fits a 14-inch laptop with brass hardware.</p>',
        );

        $markdown = ProductMarkdown::render($product);

        self::assertStringContainsString('# Leather Satchel', $markdown);
        self::assertStringContainsString('- **URL:** https://example.com/product/leather-satchel/', $markdown);
        self::assertStringContainsString('- **SKU:** SAT-001', $markdown);
        self::assertStringContainsString('- **Price:** $129.00 (Regular: $159.00)', $markdown);
        self::assertStringContainsString('- **Availability:** In stock', $markdown);
        self::assertStringContainsString('- **Categories:** Bags, Travel', $markdown);
        self::assertStringContainsString("## Summary\n\nCompact daily satchel crafted in **Marrakesh**.", $markdown);
        self::assertStringContainsString("## Details\n\nFits a 14-inch laptop with brass hardware.", $markdown);
        self::assertStringContainsString("## Specifications\n\n- **Material:** Full-grain leather\n- **Color:** Cognac", $markdown);
    }

    public function testRendersNumericAttributeLabels(): void
    {
        $product = new ProductData(
            name: 'Leather Satchel',
            url: 'https://example.com/product/leather-satchel/',
            attributes: ['123' => 'Cognac', '007' => 'Leather'],
        );

        $markdown = ProductMarkdown::render($product);

        self::assertStringContainsString("## Specifications\n\n- **123:** Cognac\n- **007:** Leather", $markdown);
    }
}
