#!/usr/bin/env bash
# Always use a fresh SQLite site. Never operate on the developer's WordPress database.
set -euo pipefail
repo=$(cd "$(dirname "$0")/../.." && pwd)
site=$(mktemp -d /tmp/agentready-test.XXXXXXXX)
cleanup() {
    if [[ -n "${server:-}" ]]; then kill "$server" 2>/dev/null || true; fi
    if [[ $site =~ ^/tmp/agentready-test\.[a-zA-Z0-9]{8}$ ]]; then rm -rf -- "$site"; fi
}
trap cleanup EXIT
cd "$site"
wp_root="$site/store"
plugins="$wp_root/wp-content/plugins"
port=$(php -r '$s=stream_socket_server("tcp://127.0.0.1:0"); echo parse_url("tcp://".stream_socket_get_name($s,false),PHP_URL_PORT);')
url="http://127.0.0.1:$port/store"
wp_cmd=(wp)
if [[ -n "${WP_CLI_PHAR:-}" ]]; then wp_cmd=(php "$WP_CLI_PHAR"); fi
# Keep WooCommerce admin redirects out of non-interactive commands.
site_wp() { "${wp_cmd[@]}" --path="$wp_root" --url="$url" --context=cli "$@"; }
site_wp core download --locale=en_US
curl -fsSL --retry 3 https://downloads.wordpress.org/plugin/sqlite-database-integration.latest-stable.zip -o sqlite.zip
unzip -q sqlite.zip -d "$plugins"
cp "$plugins/sqlite-database-integration/db.copy" "$wp_root/wp-content/db.php"
site_wp config create --dbname=agentreadytest --dbuser=unused --skip-check --skip-salts --extra-php <<'PHP'
define('DISABLE_WP_CRON', true);
define('WP_ENVIRONMENT_TYPE', 'local');
define('AUTOMATIC_UPDATER_DISABLED', true);
define('WP_HTTP_BLOCK_EXTERNAL', true);
PHP
site_wp core install --title='Audit & Store' --admin_user=review --admin_email=review@example.test --skip-email --admin_password="$(php -r 'echo bin2hex(random_bytes(24));')"
site_wp rewrite structure '/%postname%/'
mkdir -p "$wp_root/wp-content/mu-plugins"
if [[ -n "${AGENTREADY_ZIP:-}" ]]; then
    site_wp plugin install "$AGENTREADY_ZIP"
else
    mkdir -p "$plugins/agentready-wp"
    cp -R "$repo/agentready.php" "$repo/src" "$plugins/agentready-wp/"
fi
cp "$repo/tests/WordPress/test-hooks.php" "$wp_root/wp-content/mu-plugins/"
site_wp plugin activate agentready-wp
php -S "127.0.0.1:$port" -t "$site" "$wp_root/index.php" >"$site/server.log" 2>&1 &
server=$!
trap 'tail -25 "$site/server.log" >&2' ERR
for i in {1..40}; do
    if curl -fsS "$url/" -o /dev/null 2>/dev/null; then break; fi
    sleep .2
done
kill -0 "$server"
check_http() { php "$repo/tests/WordPress/check.php" "$url" "$1"; }
check_http fresh
site_wp option update agentready_settings '{"post_types":["page"]}' --format=json
check_http pages
site_wp option delete agentready_settings
curl -fsSL --retry 3 https://downloads.wordpress.org/plugin/woocommerce.latest-stable.zip -o woo.zip
unzip -q woo.zip -d "$plugins"
site_wp plugin activate woocommerce
site_wp eval-file "$repo/tests/WordPress/seed.php"
site_wp rewrite flush
check_http woo
if site_wp agentready markdown "$(site_wp option get agentready_test_protected_id)" >cli.log 2>&1; then
    echo 'Protected CLI export unexpectedly succeeded' >&2
    exit 1
fi
grep -q 'unavailable for public Markdown' cli.log
site_wp agentready markdown "$(site_wp option get agentready_test_public_id)" | grep -F 'Ocean blue'
site_wp option update agentready_settings '{"enable_markdown":true,"enable_llms_txt":true,"enable_api_discovery":true,"enable_openapi":true}' --format=json
check_http discovery
site_wp eval-file "$repo/tests/WordPress/cache.php"
site_wp option update permalink_structure ''
check_http plain
site_wp plugin deactivate agentready-wp
if site_wp plugin is-active agentready-wp; then
    echo 'Plugin remained active after deactivation' >&2
    exit 1
fi
check_http deactivated
echo 'WordPress and WooCommerce integration checks passed.'
