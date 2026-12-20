=== AgentReady for WordPress & WooCommerce ===
Contributors: kupleron
Tags: markdown, llms-txt, woocommerce, content-negotiation, ai
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Serve Markdown via HTTP content negotiation with Vary: Accept headers, cached /llms.txt, WooCommerce product Markdown, and optional API discovery.

== Description ==

AgentReady for WordPress & WooCommerce implements the server-side features audited by the open-source AgentReady CLI:

* Serves `text/markdown` when clients explicitly send `Accept: text/markdown`.
* Emits `Vary: Accept` on both HTML and Markdown responses when caches honor this header.
* Publishes a cached `/llms.txt` index with automatic invalidation on publish, update, trash, or delete.
* Adds structured WooCommerce product Markdown (SKU, price, stock status, categories, visible attributes) when WooCommerce is active. Unset prices are omitted.
* Excludes private, draft, password-protected content even with a password cookie, search, admin, cart, checkout, account pages, and hidden products from public output.
* Optional opt-in `/.well-known/api-catalog` and read-only public `/openapi.json` endpoints.
* WP-CLI commands: `wp agentready status`, `wp agentready llms [--refresh]`, and `wp agentready markdown <post-id>`.

== Installation ==

1. Download agentready-wp-0.1.0.zip from https://github.com/kupleron/agentready-wp/releases and upload it through the plugin installer.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Review settings under **Settings > AgentReady**.
4. Ensure endpoint requests reach WordPress and proxies honor Vary: Accept.

For plain or index.php permalinks, append /index.php?agentready_endpoint=llms to the site home URL. When enabled, API discovery links use the same format with api-catalog and openapi.

To build the ZIP from a source checkout, run `php tools/package.php` with PHP ZipArchive enabled. The ZIP and its .sha256 checksum are written to dist/.

Test an eligible public page with `curl -i -H "Accept: text/markdown" https://example.com/sample-page/`.

API discovery is opt-in and respects the configured site and REST URLs, including subdirectory installations. The cache TTL controls the llms.txt transient. The Markdown CLI command requires a public post with an enabled post type.

== Changelog ==

= 0.1.0 =
* Initial release with pure-PHP core library, Markdown content negotiation, Vary: Accept headers, cached /llms.txt, WooCommerce product integration, opt-in API discovery, Settings API screen, and WP-CLI commands.
