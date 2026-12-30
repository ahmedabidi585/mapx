<?php

namespace App\Services\Payments;

use App\DTO\PaymentSession;
use App\DTO\PaymentWebhookResult;
use App\Enums\PaymentResultStatus;
use App\Models\TokenPurchase;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Adapter skeleton for Tunisian payment gateways (e.g. ClicToPay / Paymee / Flouci).
 *
 * Before enabling in production:
 *  1. Register a merchant account and obtain live API credentials.
 *  2. Implement the exact checkout request/response and callback signature
 *     specification of the chosen provider.
 *  3. Ensure compliance with Tunisian commercial, tax and e-payment regulations
 *     (invoice numbering, VAT, data protection, payment card handling).
 *  4. Set MAPX_PAYMENT_PROVIDER=tunisia and configure config/tokens.php.
 */
class TunisianPaymentProvider extends AbstractPaymentProvider
{
    public function name(): string
    {
        return 'tunisia';
    }

    public function createCheckout(TokenPurchase $purchase): PaymentSession
    {
        $baseUrl = config('tokens.providers.tunisia.base_url');
        $apiKey = config('tokens.providers.tunisia.api_key');

        if (! $baseUrl || ! $apiKey) {
            throw new RuntimeException('Tunisian payment provider is not configured.');
        }

        $response = Http::withToken($apiKey)->post(rtrim($baseUrl, '/').'/checkout', [
            'merchant_id' => config('tokens.providers.tunisia.merchant_id'),
            'order_id' => $purchase->payment_reference,
            'amount' => $purchase->amount,
            'currency' => $purchase->currency,
            'description' => "MAP X Tokens — {$purchase->package->name}",
            'return_url' => rtrim(config('tokens.frontend_url'), '/')."/checkout/status/{$purchase->id}",
            'webhook_url' => route('api.payments.webhook'),
        ]);

        $response->throw();
        $body = $response->json() ?? [];

        return new PaymentSession(
            paymentReference: (string) ($body['payment_reference'] ?? $purchase->payment_reference),
            checkoutUrl: (string) ($body['checkout_url'] ?? ''),
            metadata: $body,
        );
    }

    public function verifyWebhook(array $payload, array $headers): bool
    {
        $secret = (string) config('tokens.webhook_secret');
        $signature = $this->headerValue($headers, 'x-provider-signature');
        $raw = $this->rawPayload($payload);

        return $signature !== '' && hash_equals(hash_hmac('sha256', $raw, $secret), $signature);
    }

    public function parseWebhook(array $payload): PaymentWebhookResult
    {
        $data = $payload['data'] ?? $payload;
        $status = strtoupper((string) ($data['status'] ?? ''));

        return new PaymentWebhookResult(
            eventId: (string) ($data['event_id'] ?? ''),
            paymentReference: (string) ($data['payment_reference'] ?? ''),
            status: in_array($status, ['SUCCESS', 'SUCCESSFUL', 'PAID'], true)
                ? PaymentResultStatus::SUCCESSFUL
                : (in_array($status, ['FAILED', 'DECLINED'], true) ? PaymentResultStatus::FAILED : PaymentResultStatus::PENDING),
            failureReason: $data['failure_reason'] ?? null,
            raw: $data,
        );
    }
}
