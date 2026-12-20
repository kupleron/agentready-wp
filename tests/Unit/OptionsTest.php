<?php

declare(strict_types=1);

namespace AgentReady\WP\WordPress {
    if (!function_exists('sanitize_key') && !function_exists(__NAMESPACE__ . '\\sanitize_key')) {
        function sanitize_key(string $key): string
        {
            return (string) preg_replace('/[^a-z0-9_\-]/', '', strtolower($key));
        }
    }
}

namespace AgentReady\WP\Tests\Unit {
    use AgentReady\WP\WordPress\Options;
    use PHPUnit\Framework\TestCase;

    final class OptionsTest extends TestCase
    {
        public function testFreshPersistedSettingsGetDefaults(): void
        {
            $settings = Options::sanitizePersisted([]);

            self::assertSame(Options::defaults(), $settings);
            self::assertTrue($settings['enable_markdown']);
            self::assertTrue($settings['enable_llms_txt']);
        }

        public function testPartialPersistedSettingsPreserveExplicitOverrides(): void
        {
            $settings = Options::sanitizePersisted([
                'enable_markdown' => false,
                'enable_api_discovery' => true,
                'post_types' => ['page'],
            ]);

            self::assertFalse($settings['enable_markdown']);
            self::assertTrue($settings['enable_llms_txt']);
            self::assertTrue($settings['enable_api_discovery']);
            self::assertFalse($settings['enable_openapi']);
            self::assertSame(['page'], $settings['post_types']);
            self::assertSame(3600, $settings['cache_ttl']);
            self::assertSame(['page', 'post', 'product'], Options::sanitizePersisted(['enable_markdown' => false])['post_types']);
        }

        public function testSubmittedCheckedFieldsRoundTrip(): void
        {
            $settings = Options::sanitize([
                'enable_markdown' => '1',
                'enable_api_discovery' => '1',
                'post_types' => ['Page', 'post', 'page', ''],
                'llms_max_items_per_section' => '10',
                'cache_ttl' => '600',
            ]);

            self::assertTrue($settings['enable_markdown']);
            self::assertFalse($settings['enable_llms_txt']);
            self::assertTrue($settings['enable_api_discovery']);
            self::assertSame(['page', 'post'], $settings['post_types']);
            self::assertSame($settings, Options::sanitizePersisted($settings));
        }

        public function testFormWithAllCheckboxesUncheckedRoundTrips(): void
        {
            $settings = Options::sanitize([
                'llms_max_items_per_section' => '25',
                'cache_ttl' => '0',
            ]);

            self::assertFalse($settings['enable_markdown']);
            self::assertFalse($settings['enable_llms_txt']);
            self::assertFalse($settings['enable_api_discovery']);
            self::assertFalse($settings['enable_openapi']);
            self::assertSame([], $settings['post_types']);
            self::assertSame(0, $settings['cache_ttl']);
            self::assertSame($settings, Options::sanitizePersisted($settings));
        }

        public function testNumericConstraintsArePreserved(): void
        {
            $settings = Options::sanitize([
                'llms_max_items_per_section' => 1000,
                'cache_ttl' => -20,
            ]);

            self::assertSame(100, $settings['llms_max_items_per_section']);
            self::assertSame(0, $settings['cache_ttl']);
        }
    }
}
