<?php

declare(strict_types=1);

namespace AgentReady\WP\WordPress;

use AgentReady\WP\Core\HtmlToMarkdown;
use AgentReady\WP\WooCommerce\WooIntegration;

/**
 * Plugin composition root.
 */
final class Plugin
{
    public function boot(): void
    {
        $converter = new HtmlToMarkdown();
        $responder = new MarkdownResponder($converter);
        $endpoints = new VirtualEndpoints();
        $settings = new SettingsPage();
        $woo = new WooIntegration();
        $cli = new CliCommand($endpoints, $responder);

        $responder->register();
        $endpoints->register();
        $settings->register();
        $woo->register();
        $cli->register();
    }
}
