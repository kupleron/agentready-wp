<?php

declare(strict_types=1);

namespace AgentReady\WP\WooCommerce;

use AgentReady\WP\Core\LlmsEntry;
use AgentReady\WP\Core\LlmsSection;
use AgentReady\WP\Core\ProductData;
use AgentReady\WP\Core\ProductMarkdown;
use AgentReady\WP\Core\UrlSafety;
use AgentReady\WP\WordPress\ContentPolicy;
use AgentReady\WP\WordPress\Options;
use AgentReady\WP\WordPress\VirtualEndpoints;
use WC_Product;
use WC_Product_Variable;
use WP_Post;

/**
 * Optional WooCommerce integration providing product Markdown and catalog sections for /llms.txt.
 */
final class WooIntegration
{
    public static function available(): bool
    {
        return class_exists('WooCommerce') && function_exists('wc_get_product');
    }

    public static function isPublicPost(WP_Post $post, bool $listing = false): bool
    {
        if (!self::available()) {
            return true;
        }

        if ($post->post_type === 'product') {
            $product = wc_get_product($post->ID);
            if (!$product instanceof WC_Product) {
                return false;
            }

            $visibility = $product->get_catalog_visibility();

            return $listing ? in_array($visibility, ['visible', 'catalog'], true) : $visibility !== 'hidden';
        }

        return $post->post_type !== 'page' || !in_array($post->ID, self::transactionalPageIds(), true);
    }

    /** @return list<int> */
    public static function transactionalPageIds(): array
    {
        if (!self::available()) {
            return [];
        }

        return array_values(array_filter([
            wc_get_page_id('cart'),
            wc_get_page_id('checkout'),
            wc_get_page_id('myaccount'),
        ], static fn (int $id): bool => $id > 0));
    }

    public function register(): void
    {
        if (!self::available()) {
            return;
        }

        add_filter('agentready_should_serve_markdown', [$this, 'blockTransactionalRoutes']);
        add_filter('agentready_render_post_markdown', [$this, 'renderProductPost'], 10, 2);
        add_filter('agentready_llms_sections', [$this, 'appendCatalogSections']);

        add_action('woocommerce_update_product', [VirtualEndpoints::class, 'flushLlmsCache']);
        add_action('woocommerce_new_product', [VirtualEndpoints::class, 'flushLlmsCache']);
        add_action('woocommerce_delete_product', [VirtualEndpoints::class, 'flushLlmsCache']);
        add_action('created_product_cat', [VirtualEndpoints::class, 'flushLlmsCache']);
        add_action('edited_product_cat', [VirtualEndpoints::class, 'flushLlmsCache']);
        add_action('delete_product_cat', [VirtualEndpoints::class, 'flushLlmsCache']);
        add_action('set_object_terms', static function (int $postId, mixed $terms, mixed $termTaxonomyIds, string $taxonomy): void {
            if ($taxonomy === 'product_cat' || $taxonomy === 'product_visibility') {
                VirtualEndpoints::flushLlmsCache();
            }
        }, 10, 4);
    }

    public function blockTransactionalRoutes(bool $allowed): bool
    {
        return $allowed && !is_cart() && !is_checkout() && !is_account_page() && !is_wc_endpoint_url();
    }

    public function renderProductPost(?string $rendered, WP_Post $post): ?string
    {
        if ($rendered !== null || $post->post_type !== 'product') {
            return $rendered;
        }

        $product = wc_get_product($post->ID);
        if (!$product instanceof WC_Product) {
            return null;
        }

        $markdown = ProductMarkdown::render($this->mapProductData($product));

        /** @var string $filtered */
        $filtered = (string) apply_filters('agentready_woocommerce_product_markdown', $markdown, $product);

        return $filtered;
    }

    /**
     * @param list<LlmsSection> $sections
     * @return list<LlmsSection>
     */
    public function appendCatalogSections(array $sections): array
    {
        $settings = Options::get();
        if (!in_array('product', $settings['post_types'], true)) {
            return $sections;
        }

        $limit = $settings['llms_max_items_per_section'];
        $products = wc_get_products([
            'status' => 'publish',
            'has_password' => false,
            'limit' => $limit,
            'visibility' => 'catalog',
            'orderby' => 'date',
            'order' => 'DESC',
        ]);

        $productEntries = [];
        if (is_array($products)) {
            foreach ($products as $product) {
                if (!$product instanceof WC_Product) {
                    continue;
                }
                $post = get_post($product->get_id());
                if (!$post instanceof WP_Post || !ContentPolicy::isPublic($post, true)) {
                    continue;
                }
                $url = $product->get_permalink();
                if (!UrlSafety::isHttpUrl($url)) {
                    continue;
                }
                $description = ContentPolicy::text(strip_shortcodes($product->get_short_description()));
                $productEntries[] = new LlmsEntry(
                    title: ContentPolicy::text($product->get_name()),
                    url: $url,
                    description: wp_trim_words($description, 20, '...'),
                );
            }
        }

        if ($productEntries !== []) {
            $sections[] = new LlmsSection('Products', $productEntries);
        }

        $terms = get_terms([
            'taxonomy' => 'product_cat',
            'hide_empty' => true,
            'number' => $limit,
        ]);

        $categoryEntries = [];
        if (is_array($terms)) {
            foreach ($terms as $term) {
                $link = get_term_link($term);
                if (!is_string($link) || !UrlSafety::isHttpUrl($link)) {
                    continue;
                }
                $categoryEntries[] = new LlmsEntry(
                    title: ContentPolicy::text($term->name),
                    url: $link,
                    description: ContentPolicy::text($term->description),
                );
            }
        }

        if ($categoryEntries !== []) {
            $sections[] = new LlmsSection('Product Categories', $categoryEntries);
        }

        return $sections;
    }

    private function mapProductData(WC_Product $product): ProductData
    {
        [$priceText, $regularPriceText] = $this->formatPrices($product);

        $categories = [];
        $terms = get_the_terms($product->get_id(), 'product_cat');
        if (is_array($terms)) {
            foreach ($terms as $term) {
                $categories[] = ContentPolicy::text($term->name);
            }
        }

        $attributes = [];
        foreach ($product->get_attributes() as $attribute) {
            if (!wc_attributes_array_filter_visible($attribute)) {
                continue;
            }
            $label = wc_attribute_label($attribute->get_name());
            if ($attribute->is_taxonomy()) {
                $options = wc_get_product_terms($product->get_id(), $attribute->get_name(), ['fields' => 'names']);
                $value = implode(', ', $options);
            } else {
                $value = implode(', ', $attribute->get_options());
            }
            if ($label !== '' && $value !== '') {
                $attributes[$label] = $value;
            }
        }

        return new ProductData(
            name: ContentPolicy::text($product->get_name()),
            url: $product->get_permalink(),
            sku: $product->get_sku(),
            priceText: $priceText,
            regularPriceText: $regularPriceText,
            isOnSale: $product->is_on_sale(),
            stockStatus: $product->get_stock_status(),
            categories: $categories,
            attributes: $attributes,
            shortDescriptionHtml: $product->get_short_description(),
            descriptionHtml: $product->get_description(),
        );
    }

    /** @return array{string, string} */
    private function formatPrices(WC_Product $product): array
    {
        if ($product instanceof WC_Product_Variable) {
            $prices = $product->get_variation_prices(true);

            return [
                self::formatPriceRange($prices['price'] ?? []),
                self::formatPriceRange($prices['regular_price'] ?? []),
            ];
        }

        $price = $product->get_price();
        $regularPrice = $product->get_regular_price();

        return [
            $price !== '' ? ContentPolicy::text(wc_price(wc_get_price_to_display($product))) : '',
            $regularPrice !== ''
                ? ContentPolicy::text(wc_price(wc_get_price_to_display($product, ['price' => (float) $regularPrice])))
                : '',
        ];
    }

    /** @param array<int, float|string> $prices */
    private static function formatPriceRange(array $prices): string
    {
        if ($prices === []) {
            return '';
        }

        $minimum = (float) min($prices);
        $maximum = (float) max($prices);
        $minimumText = ContentPolicy::text(wc_price($minimum));

        return $minimum === $maximum
            ? $minimumText
            : sprintf(
                _x('%1$s – %2$s', 'Price range: from-to', 'agentready-wp'),
                $minimumText,
                ContentPolicy::text(wc_price($maximum)),
            );
    }
}
