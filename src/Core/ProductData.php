<?php

declare(strict_types=1);

namespace AgentReady\WP\Core;

final readonly class ProductData
{
    /**
     * @param list<string>             $categories
     * @param array<array-key, string> $attributes
     */
    public function __construct(
        public string $name,
        public string $url,
        public string $sku = '',
        public string $priceText = '',
        public string $regularPriceText = '',
        public bool $isOnSale = false,
        public string $stockStatus = '',
        public array $categories = [],
        public array $attributes = [],
        public string $shortDescriptionHtml = '',
        public string $descriptionHtml = '',
    ) {
    }
}
