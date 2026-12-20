<?php
/**
 * Plugin Name:       AgentReady for WordPress & WooCommerce
 * Plugin URI:        https://github.com/kupleron/agentready-wp
 * Description:       Serve clean Markdown via HTTP content negotiation with Vary: Accept headers, cached /llms.txt, WooCommerce product Markdown, and optional API discovery.
 * Version:           0.1.0
 * Requires at least: 6.4
 * Requires PHP:      8.2
 * Author:            Khalid Souhal
 * Author URI:        https://souh.al
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       agentready-wp
 *
 * Copyright (C) 2026 Khalid Souhal
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
} else {
    spl_autoload_register(static function (string $class): void {
        $prefix = 'AgentReady\\WP\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }

        $relative = substr($class, strlen($prefix));
        $file = __DIR__ . '/src/' . str_replace('\\', '/', $relative) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    });
}

register_activation_hook(__FILE__, [\AgentReady\WP\WordPress\VirtualEndpoints::class, 'activate']);
register_deactivation_hook(__FILE__, [\AgentReady\WP\WordPress\VirtualEndpoints::class, 'deactivate']);

add_action('plugins_loaded', static function (): void {
    (new \AgentReady\WP\WordPress\Plugin())->boot();
});
