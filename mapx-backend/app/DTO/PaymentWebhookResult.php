<?php

namespace App\DTO;

use App\Enums\PaymentResultStatus;

class PaymentWebhookResult
{
    public function __construct(
        public readonly string $eventId,
        public readonly string $paymentReference,
        public readonly PaymentResultStatus $status,
        public readonly ?string $failureReason = null,
        public readonly array $raw = [],
    ) {}
}
