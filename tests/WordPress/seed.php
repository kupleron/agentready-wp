<?php
// Run inside the disposable WP-CLI instance after WooCommerce activation.
update_option('woocommerce_coming_soon', 'no');
update_option('woocommerce_store_pages_only', 'no');
update_option('woocommerce_currency', 'USD');
WC_Install::create_pages();

foreach (['public', 'hidden', 'protected', 'free'] as $type) {
    $product = new WC_Product_Simple();
    $product->set_name(ucfirst($type) . ' mug');
    $product->set_slug($type . '-mug');
    $product->set_status('publish');
    $product->set_short_description($type . ' description');
    if ($type === 'hidden') {
        $product->set_catalog_visibility('hidden');
    }
    if ($type === 'free') {
        $product->set_regular_price('0');
    }
    $attributes = [];
    foreach (['Color' => 'Ocean blue', 'Internal' => 'Warehouse B'] as $name => $value) {
        $attribute = new WC_Product_Attribute();
        $attribute->set_name($name);
        $attribute->set_options([$value]);
        $attribute->set_visible($name === 'Color');
        $attributes[] = $attribute;
    }
    $product->set_attributes($attributes);
    $id = $product->save();
    if ($type === 'protected') {
        wp_update_post(['ID' => $id, 'post_password' => 'test-password']);
    }
    update_option('agentready_test_' . $type . '_id', $id);
}

$parent = new WC_Product_Variable();
$parent->set_name('Variable mug');
$parent->set_slug('variable-mug');
$parent->set_status('publish');
$size = new WC_Product_Attribute();
$size->set_name('Size');
$size->set_options(['Small', 'Large']);
$size->set_variation(true);
$parent->set_attributes([$size]);
$parentId = $parent->save();
foreach (['Small' => '10', 'Large' => '20'] as $name => $price) {
    $child = new WC_Product_Variation();
    $child->set_parent_id($parentId);
    $child->set_attributes(['size' => $name]);
    $child->set_regular_price($price);
    $child->set_status('publish');
    $child->save();
}
WC_Product_Variable::sync($parentId);
