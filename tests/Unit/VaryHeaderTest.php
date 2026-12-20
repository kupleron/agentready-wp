<?php

declare(strict_types=1);

namespace AgentReady\WP\Tests\Unit;

use AgentReady\WP\Core\VaryHeader;
use PHPUnit\Framework\TestCase;

final class VaryHeaderTest extends TestCase
{
    public function testEmptyHeaderReturnsAccept(): void
    {
        self::assertSame('Accept', VaryHeader::merge(''));
    }

    public function testAppendsAcceptToExistingTokens(): void
    {
        self::assertSame('Accept-Encoding, Origin, Accept', VaryHeader::merge('Accept-Encoding, Origin'));
    }

    public function testDeduplicatesCaseInsensitively(): void
    {
        self::assertSame('accept, Accept-Encoding', VaryHeader::merge('accept, Accept-Encoding, ACCEPT'));
    }

    public function testPreservesWildcard(): void
    {
        self::assertSame('*', VaryHeader::merge('*'));
        self::assertSame('*', VaryHeader::merge('Accept-Encoding, *'));
    }
}
