<?php

declare(strict_types=1);

namespace AgentReady\WP\WordPress;

use AgentReady\WP\WooCommerce\WooIntegration;
use WP_Post;

/** Common visibility rules for public documents, directories and CLI exports. */
final class ContentPolicy
{
    public static function isPublic(WP_Post $post, bool $listing = false): bool
    {
        // A valid password cookie must never make protected content public.
        if ($post->post_status !== 'publish' || $post->post_password !== '' || !is_post_publicly_viewable($post)) {
            return false;
        }

        return WooIntegration::isPublicPost($post, $listing);
    }

    /** @param list<string> $types */
    public static function includes(WP_Post $post, array $types, bool $listing = false): bool
    {
        return in_array($post->post_type, $types, true) && self::isPublic($post, $listing);
    }

    /** Convert entities added by WordPress display filters back to plain text. */
    public static function text(string $value): string
    {
        return html_entity_decode(wp_strip_all_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
