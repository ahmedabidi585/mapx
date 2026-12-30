<?php

namespace App\DTO;

class PaymentSession
{
    public function __construct(
        public readonly string $paymentReference,
        public readonly string $checkoutUrl,
        public readonly array $metadata = [],
    ) {}
}
