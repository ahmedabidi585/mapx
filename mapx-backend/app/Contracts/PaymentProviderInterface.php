<?php

namespace App\Contracts;

use App\DTO\PaymentSession;
use App\DTO\PaymentWebhookResult;
use App\Models\TokenPurchase;

interface PaymentProviderInterface
{
    /** Short driver name stored on token_purchases.provider. */
    public function name(): string;

    /** Create a hosted checkout session and return its reference & redirect URL. */
    public function createCheckout(TokenPurchase $purchase): PaymentSession;

    /**
     * Server-side verification of the provider callback / webhook signature.
     * Must never trust a frontend success message.
     */
    public function verifyWebhook(array $payload, array $headers): bool;

    /** Normalize a verified provider payload into a payment result. */
    public function parseWebhook(array $payload): PaymentWebhookResult;

    /** Whether the driver offers a development-only local simulation path. */
    public function supportsLocalSimulation(): bool;

    /** Sign a payload using the provider's webhook signing scheme. */
    public function signPayload(array $payload): string;
}
