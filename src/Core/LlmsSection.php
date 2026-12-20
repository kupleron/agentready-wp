<?php

declare(strict_types=1);

namespace AgentReady\WP\Core;

final readonly class LlmsSection
{
    /**
     * @param list<LlmsEntry> $entries
     */
    public function __construct(
        public string $heading,
        public array $entries,
    ) {
    }
}
