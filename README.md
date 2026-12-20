# AgentReady for WordPress & WooCommerce

A lightweight PHP 8.2+ WordPress plugin that implements what the [AgentReady CLI](https://github.com/kupleron/agentready) audits:

- **HTTP content negotiation (`text/markdown`):** Serves clean Markdown when a client explicitly requests `Accept: text/markdown`, while blocking private, draft, password-protected, search, admin, and WooCommerce transactional routes (cart, checkout, account).
- **Cache-safe `Vary: Accept` headers:** Merges `Vary: Accept` on both HTML and Markdown responses without clobbering existing `Vary` tokens when caches honor that header.
- **Cached `/llms.txt`:** Publishes a `/llms.txt` (`text/plain; charset=utf-8`) starting with `# <Site Name>` and automatically invalidates it when posts, pages, products, or site settings change.
- **WooCommerce product Markdown:** When WooCommerce is active, product pages render structured Markdown containing URL, SKU, price (including regular price when on sale), stock status, categories, summary, details, and visible attributes. Unset prices are omitted, and hidden products are excluded.
- **Optional API discovery (opt-in):** Disabled by default for privacy. When enabled, emits `Link` discovery headers and serves `/.well-known/api-catalog` (`application/linkset+json`) and a safe, read-only `/openapi.json` (`3.1.0`) covering public WordPress/WooCommerce endpoints only.
- **WP-CLI support:** `wp agentready llms [--refresh]`, `wp agentready markdown <post-id>`, and `wp agentready status`.

Created by [Khalid Souhal](https://souh.al/).

## Requirements

- WordPress 6.4+
- PHP 8.2+ with `ext-dom`, `ext-json`, and `ext-libxml`
- WooCommerce 8+ (optional; loads only when active)
- Zero runtime Composer dependencies (includes a built-in PSR-4 autoloader fallback)

## Installation

Download `agentready-wp-0.1.0.zip` from [GitHub Releases](https://github.com/kupleron/agentready-wp/releases). In WordPress, choose **Plugins → Add New → Upload Plugin**, upload the ZIP, and activate it. Endpoint requests must reach WordPress.

To build the package from a source checkout, use PHP with the ZipArchive extension:

```sh
php tools/package.php
```

This writes `dist/agentready-wp-0.1.0.zip` and its `.sha256` checksum.

To check a public page after activation, replace the example URL with a page on your site:

```sh
curl -i -H "Accept: text/markdown" https://example.com/sample-page/
```

An eligible page returns Markdown and a `Vary: Accept` header.

For plain or `index.php` permalinks, use `/index.php?agentready_endpoint=llms` under your site's home URL. The optional API discovery links use the same format with `api-catalog` and `openapi`. Disabled endpoints leave existing handlers in control.

## Configuration

Go to **Settings → AgentReady** to configure:

| Setting | Default | Description |
| --- | --- | --- |
| Markdown negotiation | Enabled | Serve `text/markdown` when `Accept` prefers Markdown and emit `Vary: Accept` |
| `llms.txt` endpoint | Enabled | Serve cached `/llms.txt` directory of published public content |
| API discovery | Disabled | Opt-in `Link` headers and `/.well-known/api-catalog` |
| OpenAPI document | Disabled | Opt-in public read-only `/openapi.json` (requires API discovery) |
| Enabled post types | `page`, `post`, `product` | Post types included in Markdown negotiation and `/llms.txt` |
| Max items per section | `25` | Maximum entries per section in `/llms.txt` (1–100) |
| Cache TTL | `3600` | Transient cache duration in seconds (`0` disables caching) |

The TTL controls the WordPress transient for generated `llms.txt`. Content and settings changes invalidate it. Proxies and CDNs must honor `Vary: Accept`. API discovery is opt-in and uses the configured site and REST URLs, including subdirectory installations.

Password-protected content stays excluded even with a password cookie. Hidden products and cart, checkout, and account pages are excluded from public output.

## Hooks & Filters

| Hook | Type | Signature | Purpose |
| --- | --- | --- | --- |
| `agentready_should_serve_markdown` | Filter | `(bool $allowed, ?\WP_Post $post)` | Allow or block Markdown on specific routes or post types |
| `agentready_render_post_markdown` | Filter | `(?string $rendered, \WP_Post $post)` | Override Markdown rendering for a post (used by WooCommerce integration) |
| `agentready_markdown_document` | Filter | `(string $markdown, \WP_Post $post)` | Modify final Markdown output before sending |
| `agentready_woocommerce_product_markdown` | Filter | `(string $markdown, \WC_Product $product)` | Customize structured WooCommerce product Markdown |
| `agentready_llms_sections` | Filter | `(list<LlmsSection> $sections)` | Add, remove, or reorder sections in `/llms.txt` |
| `agentready_llms_output` | Filter | `(string $output)` | Modify the final rendered `/llms.txt` string |
| `agentready_cache_ttl` | Filter | `(int $seconds)` | Override transient cache TTL |

## WP-CLI

```sh
wp agentready status
wp agentready llms
wp agentready llms --refresh
wp agentready markdown 42
```

The Markdown CLI command requires a public post whose type is enabled in plugin settings.

## Architecture

Business logic lives in `src/Core/` with **zero WordPress dependencies**, keeping it unit-testable and statically verifiable at PHPStan level 8. WordPress and WooCommerce adapters in `src/WordPress/` and `src/WooCommerce/` are thin hook layers around those pure classes. See [docs/architecture.md](docs/architecture.md) for caching, `Vary: Accept`, and abstraction trade-offs.

## Development

```sh
composer install
composer check          # runs PHPStan level 8 + PHPUnit 11
composer validate --strict
```

The standalone fixture uses synthetic content. Run it to test directly with the `agentready` CLI:

```sh
php -S 127.0.0.1:8089 tests/Fixture/router.php
node ../agentready/dist/cli.js audit http://127.0.0.1:8089/ --strict
node ../agentready/dist/cli.js audit http://127.0.0.1:8089/product/leather-satchel/ --strict
```

For a real integration test on Linux or WSL, run `bash tests/WordPress/run.sh`. It builds a disposable WordPress and WooCommerce SQLite site outside the repository. It requires PHP 8.3+ with SQLite extensions, WP-CLI available as `wp`, `curl`, `unzip`, and Internet access.

## License

Copyright © 2026 Khalid Souhal. Released under [GPL-2.0-or-later](LICENSE).
