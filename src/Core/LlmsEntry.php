<?php

declare(strict_types=1);

namespace AgentReady\WP\Core;

final readonly class LlmsEntry
{
    public function __construct(
        public string $title,
        public string $url,
        public string $description = '',
    ) {
    }
}
