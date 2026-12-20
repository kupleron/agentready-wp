<?php

declare(strict_types=1);

namespace AgentReady\WP\Core;

/**
 * Renders structured Markdown for WooCommerce products.
 */
final class ProductMarkdown
{
    public static function render(ProductData $product): string
    {
        $converter = new HtmlToMarkdown();
        $name = self::singleLine($product->name);
        $blocks = ['# ' . UrlSafety::escapeMarkdownText($name !== '' ? $name : 'Product')];

        $meta = [];
        if (UrlSafety::isHttpUrl($product->url)) {
            $meta[] = '- **URL:** ' . UrlSafety::escapeDestination(trim($product->url));
        }

        $sku = self::singleLine($product->sku);
        if ($sku !== '') {
            $meta[] = '- **SKU:** ' . UrlSafety::escapeMarkdownText($sku);
        }

        $price = self::singleLine($product->priceText);
        if ($price !== '') {
            $priceLine = '- **Price:** ' . UrlSafety::escapeMarkdownText($price);
            $regular = self::singleLine($product->regularPriceText);
            if ($product->isOnSale && $regular !== '' && $regular !== $price) {
                $priceLine .= ' (Regular: ' . UrlSafety::escapeMarkdownText($regular) . ')';
            }
            $meta[] = $priceLine;
        }

        $stock = self::formatStockStatus($product->stockStatus);
        if ($stock !== '') {
            $meta[] = '- **Availability:** ' . UrlSafety::escapeMarkdownText($stock);
        }

        $categories = array_values(array_filter(
            array_map(static fn (string $cat): string => self::singleLine($cat), $product->categories),
            static fn (string $cat): bool => $cat !== ''
        ));
        if ($categories !== []) {
            $meta[] = '- **Categories:** ' . UrlSafety::escapeMarkdownText(implode(', ', $categories));
        }

        if ($meta !== []) {
            $blocks[] = implode("\n", $meta);
        }

        $short = trim($converter->convertFragment($product->shortDescriptionHtml, $product->url));
        if ($short !== '') {
            $blocks[] = "## Summary\n\n" . $short;
        }

        $details = trim($converter->convertFragment($product->descriptionHtml, $product->url));
        if ($details !== '') {
            $blocks[] = "## Details\n\n" . $details;
        }

        $specs = [];
        foreach ($product->attributes as $label => $value) {
            $cleanLabel = self::singleLine((string) $label);
            $cleanValue = self::singleLine($value);
            if ($cleanLabel !== '' && $cleanValue !== '') {
                $specs[] = '- **' . UrlSafety::escapeMarkdownText($cleanLabel) . ':** ' . UrlSafety::escapeMarkdownText($cleanValue);
            }
        }
        if ($specs !== []) {
            $blocks[] = "## Specifications\n\n" . implode("\n", $specs);
        }

        return implode("\n\n", $blocks) . "\n";
    }

    private static function formatStockStatus(string $status): string
    {
        return match (strtolower(trim($status))) {
            'instock' => 'In stock',
            'outofstock' => 'Out of stock',
            'onbackorder' => 'On backorder',
            default => self::singleLine($status),
        };
    }

    private static function singleLine(string $text): string
    {
        return trim((string) preg_replace('/[\t\n\f\r ]+/u', ' ', $text));
    }
}
