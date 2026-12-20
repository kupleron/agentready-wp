<?php

declare(strict_types=1);

namespace AgentReady\WP\WordPress;

use WP_CLI;
use WP_Post;

/**
 * WP-CLI commands for inspecting and generating AgentReady outputs.
 */
final class CliCommand
{
    public function __construct(
        private readonly VirtualEndpoints $endpoints,
        private readonly MarkdownResponder $responder,
    ) {
    }

    public function register(): void
    {
        if (!defined('WP_CLI') || !constant('WP_CLI') || !class_exists(WP_CLI::class)) {
            return;
        }

        WP_CLI::add_command('agentready', $this);
    }

    /**
     * Print the generated /llms.txt document.
     *
     * ## OPTIONS
     *
     * [--refresh]
     * : Bypass and rebuild the cached transient.
     *
     * @param list<string>          $args
     * @param array<string, string> $assocArgs
     */
    public function llms(array $args, array $assocArgs): void
    {
        $refresh = isset($assocArgs['refresh']);
        WP_CLI::line($this->endpoints->getLlmsTxt($refresh));
    }

    /**
     * Export a single published post, page, or product as Markdown.
     *
     * ## OPTIONS
     *
     * <post-id>
     * : The numeric ID of the WordPress post.
     *
     * @param list<string>          $args
     * @param array<string, string> $assocArgs
     */
    public function markdown(array $args, array $assocArgs): void
    {
        $postId = isset($args[0]) ? (int) $args[0] : 0;
        if ($postId <= 0) {
            WP_CLI::error('Provide a valid numeric post ID.');
            return;
        }

        $post = get_post($postId);
        if (!$post instanceof WP_Post || !ContentPolicy::includes($post, Options::get()['post_types'])) {
            WP_CLI::error(sprintf('Post %d is unavailable for public Markdown export.', $postId));
            return;
        }

        WP_CLI::line($this->responder->renderPost($post));
    }

    /**
     * Show active AgentReady plugin configuration.
     *
     * @param list<string>          $args
     * @param array<string, string> $assocArgs
     */
    public function status(array $args, array $assocArgs): void
    {
        $settings = Options::get();
        WP_CLI::line('Markdown negotiation: ' . ($settings['enable_markdown'] ? 'enabled' : 'disabled'));
        WP_CLI::line('llms.txt endpoint: ' . ($settings['enable_llms_txt'] ? 'enabled' : 'disabled'));
        WP_CLI::line('API discovery: ' . ($settings['enable_api_discovery'] ? 'enabled' : 'disabled'));
        WP_CLI::line('OpenAPI document: ' . ($settings['enable_openapi'] ? 'enabled' : 'disabled'));
        WP_CLI::line('Post types: ' . implode(', ', $settings['post_types']));
        WP_CLI::line('Cache TTL: ' . $settings['cache_ttl'] . 's');
    }
}
