<?php
// Only loaded on the disposable installation. Simulate a site with another API owner.
add_filter('rest_url_prefix', static fn () => 'my-api');
add_action('template_redirect', static function () {
    if (wp_parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/store/openapi.json') {
        status_header(200);
        header('Content-Type: application/json');
        echo '{"owner":"existing"}';
        exit;
    }
}, 9);
add_filter('agentready_should_serve_markdown', static function ($allowed, $post) {
    return $allowed || ($post instanceof WP_Post && isset($_GET['force_markdown']));
}, 20, 2);
add_filter('post_password_required', static fn ($required) => $required && !isset($_GET['force_markdown']));
