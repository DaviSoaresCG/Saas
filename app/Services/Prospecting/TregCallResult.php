<?php

namespace App\Services\Prospecting;

readonly class TregCallResult
{
    /**
     * @param array<string, mixed> $body
     */
    public function __construct(
        public bool $ok,
        public int $status,
        public array $body,
        public int $costMicro,
        public ?string $servedBy = null,
        public ?string $error = null,
    ) {
    }
}
