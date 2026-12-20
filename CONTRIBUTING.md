# Contributing

Thanks for helping improve AgentReady for WordPress & WooCommerce.

## Local setup

1. Install PHP 8.2+ (with `dom`, `json`, and `libxml` enabled) and Composer.
2. Run `composer install`.
3. Run `composer check` to execute PHPStan (level 8) and PHPUnit 11.

To build the release ZIP and SHA-256 checksum locally, install the PHP ZipArchive extension and run `php tools/package.php`. The files are written to `dist/`.

## Guidelines

- Keep `src/Core/` free of WordPress and WooCommerce globals so core logic stays fast to test and easy to reuse.
- Add unit tests for every new core behavior or edge case.
- Verify HTTP contract changes against `tests/Fixture/router.php` using the `agentready` CLI in `--strict` mode when possible.
- Preserve GPL-2.0-or-later license compatibility.

## Integration testing

The standalone fixture in `tests/Fixture/router.php` uses synthetic content. On Linux or WSL, run `bash tests/WordPress/run.sh` for a real WordPress and WooCommerce test. The script creates a disposable SQLite site outside the repository. It requires PHP 8.3+ with SQLite extensions, WP-CLI available as `wp`, `curl`, `unzip`, and Internet access.

To test the packaged plugin, provide its absolute path. This matches the installation step in CI.

```sh
php tools/package.php
(cd dist && sha256sum --check agentready-wp-0.1.0.zip.sha256)
AGENTREADY_ZIP="$PWD/dist/agentready-wp-0.1.0.zip" bash tests/WordPress/run.sh
```
