<?php

declare(strict_types=1);

namespace AgentReady\WP\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;

final class HttpContractTest extends TestCase
{
    public function testFixtureServerSatisfiesAgentReadyContract(): void
    {
        $port = $this->findFreePort();
        $router = dirname(__DIR__) . '/Fixture/router.php';
        $php = PHP_BINARY;
        $address = '127.0.0.1:' . $port;
        $baseUrl = 'http://' . $address;

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $command = [$php, '-S', $address, $router];
        $process = proc_open($command, $descriptors, $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Failed to start PHP built-in test server.');
        }

        try {
            $this->waitForServer('127.0.0.1', $port);

            $html = $this->request($baseUrl . '/', ['Accept: text/html']);
            self::assertSame(200, $html['status']);
            self::assertStringContainsString('text/html', $html['headers']['content-type'] ?? '');
            self::assertStringContainsString('accept', strtolower($html['headers']['vary'] ?? ''));
            self::assertStringContainsString('rel="api-catalog"', $html['headers']['link'] ?? '');
            self::assertStringContainsString('rel="service-desc"', $html['headers']['link'] ?? '');

            $mdHome = $this->request($baseUrl . '/', ['Accept: text/markdown']);
            self::assertSame(200, $mdHome['status']);
            self::assertStringContainsString('text/markdown', $mdHome['headers']['content-type'] ?? '');
            self::assertStringContainsString('accept', strtolower($mdHome['headers']['vary'] ?? ''));
            self::assertStringContainsString('# Atlas Goods', $mdHome['body']);
            self::assertStringContainsString('**Marrakesh**', $mdHome['body']);

            $mdProduct = $this->request($baseUrl . '/product/leather-satchel/', ['Accept: text/markdown']);
            self::assertSame(200, $mdProduct['status']);
            self::assertStringContainsString('text/markdown', $mdProduct['headers']['content-type'] ?? '');
            self::assertStringContainsString('- **SKU:** SAT-001', $mdProduct['body']);
            self::assertStringContainsString('- **Price:** $129.00 (Regular: $159.00)', $mdProduct['body']);

            $llms = $this->request($baseUrl . '/llms.txt');
            self::assertSame(200, $llms['status']);
            self::assertStringContainsString('text/plain', $llms['headers']['content-type'] ?? '');
            self::assertStringStartsWith('# Atlas Goods', $llms['body']);

            $catalog = $this->request($baseUrl . '/.well-known/api-catalog');
            self::assertSame(200, $catalog['status']);
            self::assertStringContainsString('application/linkset+json', $catalog['headers']['content-type'] ?? '');
            $catalogData = json_decode($catalog['body'], true);
            self::assertIsArray($catalogData);
            self::assertArrayHasKey('linkset', $catalogData);

            $openapi = $this->request($baseUrl . '/openapi.json');
            self::assertSame(200, $openapi['status']);
            self::assertStringContainsString('application/openapi+json', $openapi['headers']['content-type'] ?? '');
            $openapiData = json_decode($openapi['body'], true);
            self::assertIsArray($openapiData);
            self::assertSame('3.1.0', $openapiData['openapi'] ?? null);
        } finally {
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            $this->terminateProcess($process);
        }
    }

    private function findFreePort(): int
    {
        $socket = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if (!is_resource($socket)) {
            throw new RuntimeException('Unable to bind ephemeral port: ' . $errstr);
        }
        $name = stream_socket_get_name($socket, false);
        fclose($socket);
        if (!is_string($name) || !str_contains($name, ':')) {
            throw new RuntimeException('Unable to determine bound port.');
        }

        return (int) substr($name, strrpos($name, ':') + 1);
    }

    private function waitForServer(string $host, int $port): void
    {
        $deadline = microtime(true) + 5.0;
        while (microtime(true) < $deadline) {
            $conn = @fsockopen($host, $port, $errno, $errstr, 0.2);
            if (is_resource($conn)) {
                fclose($conn);
                return;
            }
            usleep(50000);
        }

        throw new RuntimeException('Test HTTP server did not start within 5 seconds.');
    }

    /**
     * @param list<string> $headers
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private function request(string $url, array $headers = []): array
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $headers),
                'ignore_errors' => true,
                'timeout' => 5,
            ],
        ]);

        $body = file_get_contents($url, false, $context);
        $rawHeaders = $http_response_header ?? [];

        $status = 0;
        $parsedHeaders = [];
        foreach ($rawHeaders as $index => $line) {
            if ($index === 0 && preg_match('/^HTTP\/\S+\s+(\d{3})/', $line, $matches) === 1) {
                $status = (int) $matches[1];
                continue;
            }
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $key = strtolower(trim($name));
                $val = trim($value);
                $parsedHeaders[$key] = isset($parsedHeaders[$key])
                    ? $parsedHeaders[$key] . ', ' . $val
                    : $val;
            }
        }

        return [
            'status' => $status,
            'headers' => $parsedHeaders,
            'body' => is_string($body) ? $body : '',
        ];
    }

    /**
     * @param resource $process
     */
    private function terminateProcess($process): void
    {
        $status = proc_get_status($process);
        if ($status['running']) {
            // The array command starts PHP directly, so this handle owns the server.
            proc_terminate($process);
        }
        proc_close($process);
    }
}
