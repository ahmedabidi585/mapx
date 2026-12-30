<?php

namespace App\Services\Payments;

use App\DTO\PaymentSession;
use App\DTO\PaymentWebhookResult;
use App\Enums\PaymentResultStatus;
use App\Models\TokenPurchase;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Adapter skeleton for international card payment providers (Stripe-style).
 *
 * Before enabling in production:
 *  1. Complete KYC/compliance and card-processing agreements.
 *  2. Implement provider-specific checkout session creation and webhook
 *     signature verification (e.g. Stripe-Signature timestamp scheme).
 *  3. Apply applicable cross-border, VAT, consumer protection and PCI-DSS rules.
 *  4. Set MAPX_PAYMENT_PROVIDER=international and configure credentials.
 */
class InternationalPaymentProvider extends AbstractPaymentProvider
{
    public function name(): string
    {
        return 'international';
    }

    public function createCheckout(TokenPurchase $purchase): PaymentSession
    {
        $baseUrl = config('tokens.providers.international.base_url');
        $apiKey = config('tokens.providers.international.api_key');

        if (! $baseUrl || ! $apiKey) {
            throw new RuntimeException('International payment provider is not configured.');
        }

        $response = Http::withToken($apiKey)->asForm()->post(rtrim($baseUrl, '/').'/checkout/sessions', [
            'payment_intent_data[metadata][payment_reference]' => $purchase->payment_reference,
            'amount' => $purchase->amount * 100, // minor units
            'currency' => strtolower($purchase->currency),
            'success_url' => rtrim(config('tokens.frontend_url'), '/')."/checkout/status/{$purchase->id}",
            'cancel_url' => rtrim(config('tokens.frontend_url'), '/')."/checkout/status/{$purchase->id}?cancelled=1",
        ]);

        $response->throw();
        $body = $response->json() ?? [];

        return new PaymentSession(
            paymentReference: (string) ($body['payment_reference'] ?? $purchase->payment_reference),
            checkoutUrl: (string) ($body['url'] ?? ''),
            metadata: $body,
        );
    }

    public function verifyWebhook(array $payload, array $headers): bool
    {
        $secret = (string) config('tokens.providers.international.webhook_secret');
        $signature = $this->headerValue($headers, 'x-provider-signature');
        $raw = $this->rawPayload($payload);

        return $secret !== '' && $signature !== '' && hash_equals(hash_hmac('sha256', $raw, $secret), $signature);
    }

    public function parseWebhook(array $payload): PaymentWebhookResult
    {
        $data = $payload['data'] ?? $payload;
        $type = (string) ($data['type'] ?? '');
        $paid = (bool) ($data['paid'] ?? false) || $type === 'checkout.session.completed';

        return new PaymentWebhookResult(
            eventId: (string) ($data['event_id'] ?? ''),
            paymentReference: (string) ($data['payment_reference'] ?? ''),
            status: $paid ? PaymentResultStatus::SUCCESSFUL : PaymentResultStatus::FAILED,
            failureReason: $paid ? null : ($data['failure_reason'] ?? 'Payment was not completed'),
            raw: $data,
        );
    }
}
