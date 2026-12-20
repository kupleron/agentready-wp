<?php

declare(strict_types=1);

namespace AgentReady\WP\WordPress;

/**
 * Typed configuration wrapper around the agentready_settings WordPress option.
 *
 * @phpstan-type Settings array{
 *     enable_markdown: bool,
 *     enable_llms_txt: bool,
 *     enable_api_discovery: bool,
 *     enable_openapi: bool,
 *     post_types: list<string>,
 *     llms_max_items_per_section: int,
 *     cache_ttl: int
 * }
 */
final class Options
{
    public const OPTION_NAME = 'agentready_settings';

    /**
     * @return Settings
     */
    public static function defaults(): array
    {
        return [
            'enable_markdown' => true,
            'enable_llms_txt' => true,
            'enable_api_discovery' => false,
            'enable_openapi' => false,
            'post_types' => ['page', 'post', 'product'],
            'llms_max_items_per_section' => 25,
            'cache_ttl' => 3600,
        ];
    }

    /**
     * @return Settings
     */
    public static function get(): array
    {
        $raw = get_option(self::OPTION_NAME, []);

        return self::sanitizePersisted($raw);
    }

    /**
     * Apply defaults only to settings absent from persisted storage.
     *
     * @return Settings
     */
    public static function sanitizePersisted(mixed $input): array
    {
        if (!is_array($input)) {
            return self::defaults();
        }

        return self::sanitize(array_replace(self::defaults(), $input));
    }

    /**
     * Sanitize a Settings API submission, where unchecked fields are omitted.
     *
     * @return Settings
     */
    public static function sanitize(mixed $input): array
    {
        $defaults = self::defaults();
        if (!is_array($input)) {
            return $defaults;
        }

        $postTypes = $defaults['post_types'];
        $submittedPostTypes = array_key_exists('post_types', $input) ? $input['post_types'] : [];
        if (is_array($submittedPostTypes)) {
            $postTypes = [];
            foreach ($submittedPostTypes as $type) {
                if (!is_string($type)) {
                    continue;
                }
                $key = sanitize_key($type);
                if ($key !== '' && !in_array($key, $postTypes, true)) {
                    $postTypes[] = $key;
                }
            }
        }

        $maxItems = isset($input['llms_max_items_per_section']) && is_numeric($input['llms_max_items_per_section'])
            ? (int) $input['llms_max_items_per_section']
            : $defaults['llms_max_items_per_section'];
        $maxItems = max(1, min(100, $maxItems));

        $cacheTtl = isset($input['cache_ttl']) && is_numeric($input['cache_ttl'])
            ? (int) $input['cache_ttl']
            : $defaults['cache_ttl'];
        $cacheTtl = max(0, min(86400, $cacheTtl));

        return [
            'enable_markdown' => !empty($input['enable_markdown']),
            'enable_llms_txt' => !empty($input['enable_llms_txt']),
            'enable_api_discovery' => !empty($input['enable_api_discovery']),
            'enable_openapi' => !empty($input['enable_openapi']),
            'post_types' => $postTypes,
            'llms_max_items_per_section' => $maxItems,
            'cache_ttl' => $cacheTtl,
        ];
    }
}
