<?php

namespace App\Services\Prospecting;

readonly class EnrichmentResult
{
    public function __construct(
        public ?string $primaryPhone,
        public ?string $secondaryPhone,
        public ?string $ownerName,
        public ?string $ownerConfidence,
        public ?string $ownerSource,
        public ?string $instagramHandle,
        public ?bool $instagramActive30d,
        public ?string $cnpj,
        public ?string $reviewCustomerName,
        public ?string $reviewPraisedService,
        public int $costMicro,
        public bool $budgetStopped = false,
    ) {
    }
}
