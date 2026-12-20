<?php

declare(strict_types=1);

/**
 * Local HTTP fixture router using AgentReady's pure-PHP Core classes.
 *
 * Run with: php -S 127.0.0.1:8089 tests/Fixture/router.php
 */

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use AgentReady\WP\Core\AcceptNegotiator;
use AgentReady\WP\Core\ApiDiscovery;
use AgentReady\WP\Core\HtmlToMarkdown;
use AgentReady\WP\Core\LlmsEntry;
use AgentReady\WP\Core\LlmsGenerator;
use AgentReady\WP\Core\LlmsSection;
use AgentReady\WP\Core\ProductData;
use AgentReady\WP\Core\ProductMarkdown;
use AgentReady\WP\Core\VaryHeader;

$host = $_SERVER['HTTP_HOST'] ?? '127.0.0.1:8089';
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$siteUrl = $scheme . '://' . $host;
$rawUri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($rawUri, PHP_URL_PATH);
$path = is_string($path) ? $path : '/';
$accept = $_SERVER['HTTP_ACCEPT'] ?? '';

$product = new ProductData(
    name: 'Leather Satchel',
    url: $siteUrl . '/product/leather-satchel/',
    sku: 'SAT-001',
    priceText: '$129.00',
    regularPriceText: '$159.00',
    isOnSale: true,
    stockStatus: 'instock',
    categories: ['Bags', 'Travel'],
    attributes: [
        'Material' => 'Full-grain leather',
        'Origin' => 'Marrakesh',
    ],
    shortDescriptionHtml: '<p>Compact daily satchel handcrafted in <strong>Marrakesh</strong>.</p>',
    descriptionHtml: '<p>Fits a 14-inch laptop with solid brass hardware and an adjustable strap.</p>',
);

if ($path === '/llms.txt') {
    $sections = [
        new LlmsSection('Pages', [
            new LlmsEntry('Atlas Goods', $siteUrl . '/', 'Handcrafted leather goods from Marrakesh.'),
        ]),
        new LlmsSection('Products', [
            new LlmsEntry($product->name, $product->url, 'Compact daily satchel handcrafted in Marrakesh.'),
        ]),
    ];
    $body = LlmsGenerator::render('Atlas Goods', 'Handcrafted leather goods from Marrakesh.', $sections);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo $body;
    return true;
}

if ($path === '/sitemap.xml') {
    header('Content-Type: application/xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    echo '  <url><loc>' . htmlspecialchars($siteUrl . '/', ENT_XML1) . '</loc></url>' . "\n";
    echo '  <url><loc>' . htmlspecialchars($siteUrl . '/product/leather-satchel/', ENT_XML1) . '</loc></url>' . "\n";
    echo '</urlset>' . "\n";
    return true;
}

if ($path === '/.well-known/api-catalog') {
    $catalog = ApiDiscovery::buildApiCatalog($siteUrl . '/', true, true);
    header('Content-Type: application/linkset+json; charset=utf-8');
    echo json_encode($catalog, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    return true;
}

if ($path === '/openapi.json') {
    $openapi = ApiDiscovery::buildOpenApi('Atlas Goods', 'Handcrafted leather goods store.', $siteUrl . '/', '1.0.0', true);
    header('Content-Type: application/openapi+json; charset=utf-8');
    echo json_encode($openapi, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    return true;
}

if ($path === '/' || $path === '/product/leather-satchel/') {
    $canonical = $siteUrl . $path;
    $linkHeaders = ApiDiscovery::buildLinkHeaders(true, true);

    if ($path === '/') {
        $jsonLd = json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => 'Atlas Goods',
            'url' => $canonical,
        ], JSON_UNESCAPED_SLASHES);

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Atlas Goods</title>
  <link rel="canonical" href="{$canonical}">
  <script type="application/ld+json">{$jsonLd}</script>
</head>
<body>
  <nav><a href="/">Home</a></nav>
  <main>
    <h1>Atlas Goods</h1>
    <p>Handcrafted leather goods made in <strong>Marrakesh</strong>.</p>
    <p><a href="/product/leather-satchel/">View Leather Satchel</a></p>
  </main>
</body>
</html>
HTML;
    } else {
        $jsonLd = json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $product->name,
            'sku' => $product->sku,
            'url' => $canonical,
        ], JSON_UNESCAPED_SLASHES);

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Leather Satchel | Atlas Goods</title>
  <link rel="canonical" href="{$canonical}">
  <script type="application/ld+json">{$jsonLd}</script>
</head>
<body>
  <nav><a href="/">Home</a></nav>
  <main>
    <h1>Leather Satchel</h1>
    <p>Price: \$129.00</p>
    <p>Compact daily satchel handcrafted in Marrakesh.</p>
  </main>
</body>
</html>
HTML;
    }

    header('Vary: ' . VaryHeader::merge('', 'Accept'));
    header('X-Content-Type-Options: nosniff');
    foreach ($linkHeaders as $link) {
        header('Link: ' . $link, false);
    }

    if (AcceptNegotiator::prefersMarkdown($accept)) {
        header('Content-Type: text/markdown; charset=utf-8');
        header('Link: <' . $canonical . '>; rel="canonical"', false);
        if ($path === '/') {
            echo (new HtmlToMarkdown())->convert($html, $canonical, 'Atlas Goods');
        } else {
            echo ProductMarkdown::render($product);
        }
        return true;
    }

    header('Content-Type: text/html; charset=utf-8');
    echo $html;
    return true;
}

http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo "Not Found\n";
return true;
