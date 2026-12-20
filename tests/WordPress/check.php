<?php

declare(strict_types=1);

// HTTP checks for the disposable site created by run.sh.
[$script, $base, $phase] = $argv;

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function request(string $path, string $accept = 'text/markdown', string $method = 'GET'): array
{
    global $base;
    $context = stream_context_create(['http' => [
        'method' => $method,
        'ignore_errors' => true,
        'follow_location' => 0,
        'timeout' => 20,
        'header' => "Accept: $accept\r\n",
    ]]);
    $body = file_get_contents($base . $path, false, $context);
    $headers = implode("\n", function_exists('http_get_last_response_headers')
        ? http_get_last_response_headers() : $http_response_header);
    check($body !== false && preg_match('/^HTTP\S+ [23]\d\d/', $headers) === 1, "$path failed\n$headers");

    return [$body, $headers];
}

function markdown(string $path): array
{
    [$body, $headers] = request($path);
    check(stripos($headers, 'Content-Type: text/markdown') !== false, "Missing Markdown on $path\n$headers");
    check(preg_match('/^Vary: .*Accept/im', $headers) === 1, "Missing Vary on $path");

    return [$body, $headers];
}

function noMarkdown(string $path): void
{
    [, $headers] = request($path);
    check(stripos($headers, 'Content-Type: text/markdown') === false, "Unexpected Markdown on $path");
}

function existingApi(): void
{
    [$body, $headers] = request('/openapi.json', 'application/json');
    check($body === '{"owner":"existing"}' && !str_contains($headers, 'rel="api-catalog"'),
        "Existing API was overridden\n$headers\n" . substr($body, 0, 300));
}

switch ($phase) {
    case 'fresh':
        [, $headers] = request('/', 'text/html');
        check(stripos($headers, 'Content-Type: text/html') !== false && preg_match('/^Vary: .*Accept/im', $headers) === 1, 'HTML negotiation failed');
        [$home, $headers] = markdown('/');
        [, $postHeaders] = request('/', 'text/markdown', 'POST');
        check(stripos($postHeaders, 'Content-Type: text/markdown') === false, 'Markdown intercepted a POST');
        [$empty, $headHeaders] = request('/llms.txt', 'text/plain', 'HEAD');
        check($empty === '' && stripos($headHeaders, 'Content-Type: text/plain') !== false, 'Incorrect HEAD response');
        check(str_contains($home, '# Audit & Store'), "Incorrect homepage title\n$home");
        check(str_contains($headers, "<$base/>; rel=\"canonical\""), "Incorrect homepage canonical\n$headers");
        [, $headers] = markdown('/category/uncategorized/');
        check(str_contains($headers, "<$base/category/uncategorized/>; rel=\"canonical\""), 'Incorrect category canonical');
        [$index, $headers] = request('/llms.txt');
        check(stripos($headers, 'Content-Type: text/plain') !== false && str_contains($index, '# Audit & Store')
            && str_contains($index, 'Hello world') && str_contains($index, 'Sample Page'), "Incorrect initial directory\n$index");
        existingApi();
        break;

    case 'pages':
        [$index] = request('/llms.txt');
        check(!str_contains($index, 'Hello world') && str_contains($index, 'Sample Page'), "Stale directory after first save\n$index");
        noMarkdown('/category/uncategorized/');
        noMarkdown('/hello-world/');
        markdown('/hello-world/?force_markdown=1');
        break;

    case 'woo':
        [$index] = request('/llms.txt');
        [$home] = markdown('/');
        foreach ([$index, $home] as $listing) {
            check(str_contains($listing, 'Public mug'), "Missing public product\n$listing");
            foreach (['Protected mug', 'Hidden mug', 'protected description', 'hidden description', '/cart/', '/checkout/', '/my-account/'] as $blocked) {
                check(!str_contains($listing, $blocked), "Found $blocked in public listing");
            }
        }
        [$public] = markdown('/product/public-mug/');
        check(str_contains($public, 'Ocean blue') && !str_contains($public, 'Warehouse B')
            && !str_contains($public, '**Price:**'), "Incorrect attributes or unset price\n$public");
        [$free] = markdown('/product/free-mug/');
        check(str_contains($free, '**Price:** $0.00'), "Incorrect zero price\n$free");
        [$variable] = markdown('/product/variable-mug/');
        check(str_contains($variable, '**Price:** $10.00 – $20.00'), "Incorrect variable price\n$variable");
        foreach (['/product/protected-mug/?force_markdown=1', '/product/hidden-mug/', '/cart/', '/checkout/', '/my-account/'] as $path) {
            noMarkdown($path);
        }
        break;

    case 'discovery':
    case 'plain':
        $plain = $phase === 'plain';
        $query = '/index.php?agentready_endpoint=';
        $catalog = $plain ? $query . 'api-catalog' : '/.well-known/api-catalog';
        $openapi = $plain ? $query . 'openapi' : '/openapi.json';
        [, $headers] = markdown('/');
        foreach (['api-catalog' => $catalog, 'service-desc' => $openapi] as $rel => $path) {
            check(substr_count($headers, "rel=\"$rel\"") === 1 && str_contains($headers, "<$base$path>; rel=\"$rel\""), "Wrong discovery headers\n$headers");
        }
        [$body] = request($catalog);
        $links = json_decode($body, true, flags: JSON_THROW_ON_ERROR)['linkset'];
        check(count($links) === 2 && $links[0]['service-desc'][0]['href'] === $base . $openapi, "Wrong API catalog\n$body");
        [$body] = request($openapi);
        $api = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        if ($plain) {
            [$index] = request($query . 'llms');
            check(str_contains($index, 'Public mug'), 'Plain directory link failed');
            $path = parse_url($links[0]['anchor'], PHP_URL_PATH);
            $parameter = $api['paths'][$path]['get']['parameters'][0] ?? [];
            check(($parameter['name'] ?? '') === 'rest_route' && in_array('/wc/store/v1/products', $parameter['schema']['enum'], true), "Invalid REST query\n$body");
        } else {
            check($links[0]['anchor'] === "$base/my-api/" && $api['servers'][0]['url'] === "$base/my-api"
                && isset($api['paths']['/wc/store/v1/products']['get']), "Wrong REST prefix or path\n$body");
        }
        break;

    case 'deactivated':
        existingApi();
        noMarkdown('/');
        break;

    default:
        throw new InvalidArgumentException($phase);
}

echo "Passed $phase HTTP checks.\n";
