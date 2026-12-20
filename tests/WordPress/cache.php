<?php

use AgentReady\WP\WordPress\VirtualEndpoints;

$endpoint = new VirtualEndpoints();
$check = static function (string $reason) use ($endpoint): void {
    if (get_transient(VirtualEndpoints::LLMS_CACHE_KEY) !== false) {
        WP_CLI::error('Stale directory after ' . $reason);
    }
    $endpoint->getLlmsTxt();
    if (!get_transient(VirtualEndpoints::LLMS_CACHE_KEY)) {
        WP_CLI::error('Transient was never populated.');
    }
};
$endpoint->getLlmsTxt();
add_filter('agentready_cache_ttl', '__return_zero');
add_filter('agentready_llms_output', static fn () => 'Uncached');
if ($endpoint->getLlmsTxt() !== 'Uncached' || get_transient(VirtualEndpoints::LLMS_CACHE_KEY) === 'Uncached') {
    WP_CLI::error('A zero TTL must bypass cache reads and writes.');
}
remove_filter('agentready_cache_ttl', '__return_zero');
remove_all_filters('agentready_llms_output');
update_option('blogdescription', 'Cache invalidation test');
$check('description change');
$term = wp_insert_term('Travel mugs', 'product_cat');
if (is_wp_error($term)) {
    WP_CLI::error($term->get_error_message());
}
$check('category creation');
wp_update_term($term['term_id'], 'product_cat', ['name' => 'Travel cups']);
$check('category rename');
wp_delete_term($term['term_id'], 'product_cat');
$check('category deletion');
update_option('permalink_structure', '/articles/%postname%/');
$check('permalink change');
update_option('home', home_url('/new-home'));
$check('home URL change');
update_option('home', get_option('siteurl'));
$check('home URL restoration');
WP_CLI::success('Directory cache invalidation checks passed.');
