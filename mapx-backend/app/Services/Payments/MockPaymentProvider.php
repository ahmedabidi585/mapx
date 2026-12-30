<?php

namespace App\Services\Payments;

use App\DTO\PaymentSession;
use App\DTO\PaymentWebhookResult;
use App\Enums\PaymentResultStatus;
use App\Models\TokenPurchase;

/**
 * Development-only payment provider.
 *
 * Checkout redirects to a local simulation screen. When the user "pays", the
 * backend constructs and verifies a signed webhook through the exact same
 * TokenPurchaseService::handleWebhook() path used by real providers.
 */
class MockPaymentProvider extends AbstractPaymentProvider
{
    public function name(): string
    {
        return 'mock';
    }

    public function createCheckout(TokenPurchase $purchase): PaymentSession
    {
        return new PaymentSession(
            paymentReference: $purchase->payment_reference,
            checkoutUrl: rtrim(config('tokens.frontend_url'), '/')."/checkout/mock/{$purchase->id}",
            metadata: ['purchase_id' => $purchase->id, 'amount' => $purchase->amount, 'currency' => $purchase->currency],
        );
    }

    public function verifyWebhook(array $payload, array $headers): bool
    {
        $signature = $this->headerValue($headers, 'x-mapx-signature');

        if ($signature === '') {
            $signature = $this->headerValue($headers, 'signature');
        }

        $signature = preg_replace('/^sha256=/', '', $signature);
        $raw = $this->rawPayload($payload);

        if ($signature === '' || $raw === '') {
            return false;
        }

        return hash_equals($this->signRaw($raw), $signature);
    }

    public function parseWebhook(array $payload): PaymentWebhookResult
    {
        $data = $payload['data'] ?? $payload;
        $status = strtoupper((string) ($data['status'] ?? 'PENDING'));
        $resultStatus = match ($status) {
            'SUCCESSFUL', 'SUCCEEDED', 'PAID' => PaymentResultStatus::SUCCESSFUL,
            'FAILED', 'DECLINED', 'CANCELLED' => PaymentResultStatus::FAILED,
            default => PaymentResultStatus::PENDING,
        };

        return new PaymentWebhookResult(
            eventId: (string) ($data['event_id'] ?? 'evt_'.hash('sha256', (string) ($data['payment_reference'] ?? '').$status)),
            paymentReference: (string) ($data['payment_reference'] ?? ''),
            status: $resultStatus,
            failureReason: $data['failure_reason'] ?? null,
            raw: $data,
        );
    }

    public function supportsLocalSimulation(): bool
    {
        return true;
    }

    public function signPayload(array $payload): string
    {
        return $this->signRaw(json_encode($payload) ?: '');
    }

    public function signRaw(string $raw): string
    {
        return hash_hmac('sha256', $raw, (string) config('tokens.webhook_secret'));
    }
}
