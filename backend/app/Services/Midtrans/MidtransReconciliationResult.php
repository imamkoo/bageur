<?php

namespace App\Services\Midtrans;

final class MidtransReconciliationResult
{
    public function __construct(
        public string $orderId,
        public string $status, // settlement, pending, expire, cancel, deny, failure, not_found, error
        public ?string $rawStatus = null,
        public ?string $fraudStatus = null,
        public ?string $observedAt = null,
        public ?float $grossAmount = null,
        public ?string $errorMessage = null,
    ) {}
}
