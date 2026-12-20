# Architecture

AgentReady for WordPress & WooCommerce is split into a **pure-PHP core** and thin **WordPress / WooCommerce adapters**.

## Layering

- **`src/Core/`**: Zero WordPress or WooCommerce globals. Handles RFC 9110 `Accept` negotiation, `Vary` header merging, URL sanitization, UTF-8 DOM-to-Markdown conversion, `/llms.txt` generation, WooCommerce product Markdown formatting, and RFC 9727 / OpenAPI 3.1.0 builders.
- **`src/WordPress/`**: Connects core classes to WordPress hooks, routing, transients, Settings API, and WP-CLI.
- **`src/WooCommerce/`**: Loads conditionally only when `class_exists('WooCommerce')` and `function_exists('wc_get_product')`. Excludes transactional routes and formats product posts using `ProductMarkdown`.

## Key Trade-offs

### 1. Strict `Accept` negotiation over wildcards
Clients that send `*/*` or `text/*` (browsers, curl defaults, uptime monitors) always receive HTML. Markdown is returned only when `text/markdown` is explicitly listed with `q > 0` and is not outranked by `text/html` or `application/xhtml+xml`.

### 2. `Vary: Accept` on both representations
Returning `Vary: Accept` only on the Markdown response is a common misconfiguration: a reverse proxy or CDN can cache the HTML response without `Vary: Accept` and serve it to Markdown clients (or vice versa). `MarkdownResponder::sendNegotiationHeaders()` merges `Accept` into existing `Vary` tokens on every eligible HTML response as well as every Markdown response. Proxies and CDNs must honor the header.

### 3. Opt-in API discovery
Exposing `/.well-known/api-catalog` and `/openapi.json` is disabled by default so existing sites do not advertise endpoints they have not reviewed. When enabled, `ApiDiscovery::buildOpenApi()` documents only public read-only endpoints (`wp/v2/posts`, `wp/v2/pages`, and optionally `wc/store/v1/products`) — never user or admin routes. URLs use the configured site and REST bases, including subdirectories. Endpoint requests must reach WordPress.

### 4. Upgrade-safe hook boundaries
WordPress and WooCommerce integrations use standard filters (`agentready_should_serve_markdown`, `agentready_render_post_markdown`, `agentready_llms_sections`) instead of overriding templates or mutating global query state. Sites can customize or disable any behavior without editing plugin files.

### 5. Zero runtime dependencies
The plugin requires only PHP 8.2+ and core extensions (`dom`, `json`, `libxml`). A PSR-4 fallback autoloader in `agentready.php` lets it run directly as a WordPress plugin zip without bundling `vendor/`.

## Visibility and caching

Password-protected content remains excluded even with a password cookie. Hidden products and cart, checkout, and account pages are excluded from public output. Product output includes visible attributes and omits an unset price. The Markdown CLI requires a public enabled post type.

The TTL controls the generated `llms.txt` transient. Content and settings changes invalidate it. External caches need their own configuration.
