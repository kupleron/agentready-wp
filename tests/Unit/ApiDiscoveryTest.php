<?php

declare(strict_types=1);

namespace AgentReady\WP\Tests\Unit;

use AgentReady\WP\Core\ApiDiscovery;
use AgentReady\WP\WordPress\DiscoveryUrls;
use AgentReady\WP\WordPress\VirtualEndpoints;
use PHPUnit\Framework\TestCase;

final class ApiDiscoveryTest extends TestCase
{
    public function testBuildsLinkHeaders(): void
    {
        self::assertSame([], ApiDiscovery::buildLinkHeaders(false, false));
        self::assertSame(
            ['</.well-known/api-catalog>; rel="api-catalog"'],
            ApiDiscovery::buildLinkHeaders(true, false)
        );
        self::assertSame(
            [
                '</.well-known/api-catalog>; rel="api-catalog"',
                '</openapi.json>; rel="service-desc"',
            ],
            ApiDiscovery::buildLinkHeaders(true, true)
        );
    }

    public function testBuildsValidApiCatalogLinkset(): void
    {
        $catalog = ApiDiscovery::buildApiCatalog('https://example.com/', true, true);

        self::assertCount(2, $catalog['linkset']);
        self::assertSame('https://example.com/wp-json/', $catalog['linkset'][0]['anchor']);
        self::assertSame('https://example.com/openapi.json', $catalog['linkset'][0]['service-desc'][0]['href']);
        self::assertSame('https://example.com/wp-json/wc/store/v1/', $catalog['linkset'][1]['anchor']);
    }

    public function testBuildsPublicOnlyOpenApiDocument(): void
    {
        $doc = ApiDiscovery::buildOpenApi('Atlas Goods', 'Handmade shop', 'https://example.com/', '1.0.0', true);

        self::assertSame('3.1.0', $doc['openapi']);
        self::assertSame('Atlas Goods Public API', $doc['info']['title']);
        self::assertArrayHasKey('/wp-json/wp/v2/posts', $doc['paths']);
        self::assertArrayHasKey('/wp-json/wp/v2/pages', $doc['paths']);
        self::assertArrayHasKey('/wp-json/wc/store/v1/products', $doc['paths']);
        self::assertArrayNotHasKey('/wp-json/wp/v2/users', $doc['paths']);
    }

    public function testBuildsDiscoveryForCustomRestPrefixAndSubdirectory(): void
    {
        $home = 'https://example.com/shop/';
        $rest = 'https://example.com/shop/rest-content/';
        $openApi = DiscoveryUrls::endpointUrl('openapi', $home, '/%postname%/');
        $catalog = DiscoveryUrls::endpointUrl('api-catalog', $home, '/%postname%/');
        self::assertSame([
            '<https://example.com/shop/.well-known/api-catalog>; rel="api-catalog"',
            '<https://example.com/shop/openapi.json>; rel="service-desc"',
        ], ApiDiscovery::buildLinkHeaders(true, true, $catalog, $openApi));
        self::assertSame([], ApiDiscovery::buildLinkHeaders(true, false, "https://example.com/a\r\nBad: header"));

        $linkset = ApiDiscovery::buildApiCatalog($home, true, true, $rest, $openApi, $rest . 'wc/store/v1');
        self::assertSame($rest, $linkset['linkset'][0]['anchor']);
        self::assertSame($openApi, $linkset['linkset'][0]['service-desc'][0]['href']);
        self::assertSame($rest . 'wc/store/v1', $linkset['linkset'][1]['anchor']);

        $doc = ApiDiscovery::buildOpenApi('Shop', '', $home, '1.0.0', true, $rest);
        self::assertSame([['url' => 'https://example.com/shop/rest-content']], $doc['servers']);
        self::assertSame(['/wp/v2/posts', '/wp/v2/pages', '/wc/store/v1/products'], array_keys($doc['paths']));
        foreach ($doc['paths'] as $path) {
            self::assertSame(['get'], array_keys($path));
        }
    }

    public function testBuildsDiscoveryForPlainPermalinks(): void
    {
        $home = 'https://example.com:8443/shop/';
        $index = $home . 'index.php';
        $rest = $index . '?rest_route=%2F';
        $openApi = $index . '?agentready_endpoint=openapi';
        self::assertSame($openApi, DiscoveryUrls::endpointUrl('openapi', $home, ''));
        self::assertSame($openApi, DiscoveryUrls::endpointUrl('openapi', $home, '/index.php/%postname%/'));
        self::assertSame([
            '<' . $index . '?agentready_endpoint=api-catalog>; rel="api-catalog"',
            '<' . $openApi . '>; rel="service-desc"',
        ], ApiDiscovery::buildLinkHeaders(true, true, $index . '?agentready_endpoint=api-catalog', $openApi));

        $woo = $index . '?rest_route=%2Fwc%2Fstore%2Fv1';
        $catalog = ApiDiscovery::buildApiCatalog($home, true, true, $rest, $openApi, $woo);
        self::assertSame($rest, $catalog['linkset'][0]['service-doc'][0]['href']);
        self::assertSame($openApi, $catalog['linkset'][0]['service-desc'][0]['href']);
        self::assertSame($woo, $catalog['linkset'][1]['service-doc'][0]['href']);

        $doc = ApiDiscovery::buildOpenApi('Shop', '', $home, '1.0.0', true, $rest);
        self::assertSame([['url' => 'https://example.com:8443']], $doc['servers']);
        self::assertSame(['/shop/index.php'], array_keys($doc['paths']));
        self::assertSame(['get'], array_keys($doc['paths']['/shop/index.php']));
        self::assertSame([
            'name' => 'rest_route',
            'in' => 'query',
            'required' => true,
            'schema' => ['type' => 'string', 'enum' => ['/wp/v2/posts', '/wp/v2/pages', '/wc/store/v1/products']],
        ], $doc['paths']['/shop/index.php']['get']['parameters'][0]);
    }

    public function testMatchesOnlyExactEndpointPathsUnderHome(): void
    {
        $home = 'https://example.com/shop/';
        self::assertSame('llms', DiscoveryUrls::matchEndpoint('/shop/llms.txt?campaign=foo', $home));
        self::assertSame('api-catalog', DiscoveryUrls::matchEndpoint('/shop/.well-known/api-catalog', $home));
        self::assertSame('openapi', DiscoveryUrls::matchEndpoint('/shop/index.php?agentready_endpoint=openapi', $home));
        self::assertSame('llms', DiscoveryUrls::matchEndpoint('/llms.txt', 'https://example.com/'));
        self::assertNull(DiscoveryUrls::matchEndpoint('/other/llms.txt', $home));
        self::assertNull(DiscoveryUrls::matchEndpoint('/shop/llms.txt/', $home));
        self::assertNull(DiscoveryUrls::matchEndpoint('/shop/page?agentready_endpoint=llms', $home));
        self::assertNull(DiscoveryUrls::matchEndpoint('/shop/index.php?agentready_endpoint=llms&p=1', $home));
        self::assertNull(DiscoveryUrls::matchEndpoint('/shop/index.php?agentready_endpoint[]=llms', $home));
    }

    public function testRemovesOnlyLegacyRulesOwnedByAgentReady(): void
    {
        $rules = [
            '^llms\.txt$' => 'index.php?agentready_endpoint=llms',
            '^\.well-known/api-catalog$' => 'index.php?agentready_endpoint=api-catalog',
            '^openapi\.json$' => 'index.php?other_plugin=openapi',
            '.*' => 'index.php?pagename=$matches[1]',
        ];
        self::assertSame([
            '^openapi\.json$' => 'index.php?other_plugin=openapi',
            '.*' => 'index.php?pagename=$matches[1]',
        ], VirtualEndpoints::withoutLegacyRules($rules));
        self::assertFalse(VirtualEndpoints::withoutLegacyRules(false));
    }
}
