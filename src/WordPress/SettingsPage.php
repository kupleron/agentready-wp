<?php

declare(strict_types=1);

namespace AgentReady\WP\WordPress;

/**
 * Lightweight Settings -> AgentReady administration screen using the WordPress Settings API.
 */
final class SettingsPage
{
    public const PAGE_SLUG = 'agentready-settings';

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addMenuPage']);
        add_action('admin_init', [$this, 'registerSettings']);
        add_action('admin_post_agentready_flush_cache', [$this, 'handleFlushCache']);
    }

    public function addMenuPage(): void
    {
        add_options_page(
            __('AgentReady Settings', 'agentready-wp'),
            __('AgentReady', 'agentready-wp'),
            'manage_options',
            self::PAGE_SLUG,
            [$this, 'renderPage']
        );
    }

    public function registerSettings(): void
    {
        register_setting(
            'agentready_settings_group',
            Options::OPTION_NAME,
            [
                'type' => 'array',
                'sanitize_callback' => [Options::class, 'sanitize'],
                'default' => Options::defaults(),
            ]
        );
    }

    public function handleFlushCache(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to perform this action.', 'agentready-wp'));
        }

        check_admin_referer('agentready_flush_cache');
        VirtualEndpoints::flushLlmsCache();

        wp_safe_redirect(add_query_arg(
            ['page' => self::PAGE_SLUG, 'agentready_flushed' => '1'],
            admin_url('options-general.php')
        ));
        exit;
    }

    public function renderPage(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $settings = Options::get();
        $postTypes = get_post_types(['public' => true], 'objects');
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('AgentReady Settings', 'agentready-wp'); ?></h1>

            <?php if (isset($_GET['agentready_flushed']) && $_GET['agentready_flushed'] === '1') : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php echo esc_html__('llms.txt cache cleared.', 'agentready-wp'); ?></p>
                </div>
            <?php endif; ?>

            <form method="post" action="options.php">
                <?php settings_fields('agentready_settings_group'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php echo esc_html__('Markdown negotiation', 'agentready-wp'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="<?php echo esc_attr(Options::OPTION_NAME); ?>[enable_markdown]" value="1" <?php checked($settings['enable_markdown']); ?> />
                                <?php echo esc_html__('Serve text/markdown when Accept prefers Markdown and emit Vary: Accept.', 'agentready-wp'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('llms.txt endpoint', 'agentready-wp'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="<?php echo esc_attr(Options::OPTION_NAME); ?>[enable_llms_txt]" value="1" <?php checked($settings['enable_llms_txt']); ?> />
                                <?php echo esc_html__('Publish a cached /llms.txt directory of public content.', 'agentready-wp'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('API discovery', 'agentready-wp'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="<?php echo esc_attr(Options::OPTION_NAME); ?>[enable_api_discovery]" value="1" <?php checked($settings['enable_api_discovery']); ?> />
                                <?php echo esc_html__('Expose /.well-known/api-catalog and HTTP Link discovery headers (opt-in).', 'agentready-wp'); ?>
                            </label>
                            <br />
                            <label>
                                <input type="checkbox" name="<?php echo esc_attr(Options::OPTION_NAME); ?>[enable_openapi]" value="1" <?php checked($settings['enable_openapi']); ?> />
                                <?php echo esc_html__('Expose read-only public /openapi.json document.', 'agentready-wp'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Enabled post types', 'agentready-wp'); ?></th>
                        <td>
                            <?php foreach ($postTypes as $postType) : ?>
                                <?php if ($postType->name === 'attachment') : ?>
                                    <?php continue; ?>
                                <?php endif; ?>
                                <?php $label = isset($postType->labels->name) && is_string($postType->labels->name) ? $postType->labels->name : $postType->name; ?>
                                <label style="display:block;margin-bottom:4px;">
                                    <input
                                        type="checkbox"
                                        name="<?php echo esc_attr(Options::OPTION_NAME); ?>[post_types][]"
                                        value="<?php echo esc_attr($postType->name); ?>"
                                        <?php checked(in_array($postType->name, $settings['post_types'], true)); ?>
                                    />
                                    <?php echo esc_html($label); ?>
                                </label>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="agentready-max-items"><?php echo esc_html__('Max items per llms.txt section', 'agentready-wp'); ?></label>
                        </th>
                        <td>
                            <input
                                id="agentready-max-items"
                                type="number"
                                min="1"
                                max="100"
                                name="<?php echo esc_attr(Options::OPTION_NAME); ?>[llms_max_items_per_section]"
                                value="<?php echo esc_attr((string) $settings['llms_max_items_per_section']); ?>"
                            />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="agentready-cache-ttl"><?php echo esc_html__('Cache TTL (seconds)', 'agentready-wp'); ?></label>
                        </th>
                        <td>
                            <input
                                id="agentready-cache-ttl"
                                type="number"
                                min="0"
                                max="86400"
                                name="<?php echo esc_attr(Options::OPTION_NAME); ?>[cache_ttl]"
                                value="<?php echo esc_attr((string) $settings['cache_ttl']); ?>"
                            />
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>

            <hr />
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="agentready_flush_cache" />
                <?php wp_nonce_field('agentready_flush_cache'); ?>
                <?php submit_button(__('Clear llms.txt cache', 'agentready-wp'), 'secondary', 'submit', false); ?>
            </form>
        </div>
        <?php
    }
}
