<?php

namespace App\Services;

use App\Contracts\PaymentProviderInterface;
use App\Enums\TokenPurchaseStatus;
use App\Enums\WalletTransactionType;
use App\Exceptions\InvalidOrderStateException;
use App\Exceptions\PaymentVerificationException;
use App\Models\AuditLog;
use App\Models\PaymentWebhookEvent;
use App\Models\TokenPackage;
use App\Models\TokenPurchase;
use App\Models\User;
use App\Notifications\TokenPurchaseFailed;
use App\Notifications\TokensCredited;
use App\Services\Invoices\InvoiceService;
use App\Services\Payments\PaymentProviderManager;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class TokenPurchaseService
{
    public function __construct(
        private readonly WalletService $walletService,
        private readonly PaymentProviderManager $paymentProviders,
        private readonly InvoiceService $invoiceService,
    ) {}

    public function provider(): PaymentProviderInterface
    {
        return $this->paymentProviders->driver();
    }

    public function initiate(User $customer, int $packageId, string $idempotencyKey): TokenPurchase
    {
        if (! $customer->isCustomer()) {
            throw new RuntimeException('Only customers may purchase token packages.', 403);
        }

        if ($idempotencyKey === '') {
            throw new RuntimeException('An idempotency key is required.');
        }

        $existing = TokenPurchase::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($existing) {
            if ($existing->user_id !== $customer->id) {
                throw new RuntimeException('Idempotency key belongs to another customer.', 409);
            }

            return $existing;
        }

        $package = TokenPackage::query()->active()->findOrFail($packageId);
        $wallet = $this->walletService->createForUser($customer);
        $provider = $this->provider();

        try {
            $purchase = DB::transaction(function () use ($customer, $wallet, $package, $provider, $idempotencyKey): TokenPurchase {
                return TokenPurchase::create([
                    'user_id' => $customer->id,
                    'wallet_id' => $wallet->id,
                    'token_package_id' => $package->id,
                    'provider' => $provider->name(),
                    'payment_reference' => 'MX-PAY-'.strtoupper(Str::random(20)),
                    'idempotency_key' => $idempotencyKey,
                    'amount' => $package->price,
                    'currency' => $package->currency,
                    'token_amount' => $package->token_amount,
                    'bonus_tokens' => $package->bonus_tokens,
                    'total_tokens' => $package->token_amount + $package->bonus_tokens,
                    'status' => TokenPurchaseStatus::PENDING,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            return TokenPurchase::query()->where('idempotency_key', $idempotencyKey)->firstOrFail();
        }

        $session = $provider->createCheckout($purchase);
        $purchase->update([
            'payment_reference' => $session->paymentReference,
            'checkout_url' => $session->checkoutUrl,
            'metadata' => $session->metadata,
        ]);

        return $purchase->refresh();
    }

    /**
     * Server-side confirmed webhook handler. This is the ONLY path that credits
     * a wallet for a purchase. Duplicate webhooks are ignored via unique
     * event IDs, unique payment references and unique ledger idempotency keys.
     */
    public function handleWebhook(array $payload, array $headers): TokenPurchase
    {
        $provider = $this->provider();

        if (! $provider->verifyWebhook($payload, $headers)) {
            throw new PaymentVerificationException('Invalid payment webhook signature.');
        }

        $result = $provider->parseWebhook($payload);

        if ($result->paymentReference === '') {
            throw new PaymentVerificationException('Missing payment reference in webhook.');
        }

        $notification = null;
        $purchase = null;

        DB::transaction(function () use ($payload, $provider, $result, &$notification, &$purchase): void {
            if (PaymentWebhookEvent::query()->where('event_id', $result->eventId)->exists()) {
                $purchase = TokenPurchase::query()->where('payment_reference', $result->paymentReference)->first();

                return;
            }

            $purchase = TokenPurchase::query()
                ->where('payment_reference', $result->paymentReference)
                ->lockForUpdate()
                ->first();

            if (! $purchase) {
                throw new RuntimeException('Unknown payment reference.', 404);
            }

            if ($purchase->status !== TokenPurchaseStatus::PENDING) {
                PaymentWebhookEvent::create([
                    'event_id' => $result->eventId,
                    'provider' => $provider->name(),
                    'payment_reference' => $purchase->payment_reference,
                    'status' => $purchase->status->value,
                    'signature_hash' => hash('sha256', (string) ($payload['raw'] ?? '')),
                    'processed_at' => now(),
                ]);

                return;
            }

            if ($result->status->value === 'SUCCESSFUL') {
                $this->walletService->creditAvailable(
                    $purchase->wallet,
                    $purchase->total_tokens,
                    WalletTransactionType::PURCHASE,
                    "purchase:{$purchase->id}",
                    [
                        'description' => "Purchase: {$purchase->package->name} ({$purchase->token_amount} + {$purchase->bonus_tokens} bonus)",
                        'reference_type' => 'token_purchase',
                        'reference_id' => $purchase->id,
                    ],
                );

                $purchase->update([
                    'status' => TokenPurchaseStatus::SUCCEEDED,
                    'paid_at' => now(),
                    'failure_reason' => null,
                ]);

                $this->invoiceService->issueForPurchase($purchase->refresh());
                $notification = new TokensCredited($purchase);
            } elseif ($result->status->value === 'FAILED') {
                $purchase->update([
                    'status' => TokenPurchaseStatus::FAILED,
                    'failure_reason' => $result->failureReason ?? 'Payment declined by provider.',
                ]);
                $notification = new TokenPurchaseFailed($purchase);
            }

            PaymentWebhookEvent::create([
                'event_id' => $result->eventId,
                'provider' => $provider->name(),
                'payment_reference' => $purchase->payment_reference,
                'status' => $result->status->value,
                'signature_hash' => hash('sha256', (string) ($payload['raw'] ?? '')),
                'processed_at' => now(),
            ]);
        });

        if ($notification && $purchase) {
            DB::afterCommit(fn () => $purchase->user->notify($notification));
        }

        return $purchase
            ? $purchase->refresh()
            : TokenPurchase::query()->where('payment_reference', $result->paymentReference)->firstOrFail();
    }

    /**
     * Development-only simulation. Builds a legitimately signed provider
     * callback and passes it through handleWebhook(); it never credits directly.
     */
    public function confirmMockPayment(TokenPurchase $purchase, User $customer, bool $success): TokenPurchase
    {
        $provider = $this->provider();

        if (app()->environment('production') && ! config('tokens.allow_mock_in_production', false)) {
            throw new InvalidOrderStateException('Mock payment simulation is disabled in production.');
        }

        if (! $provider->supportsLocalSimulation() || config('tokens.payment_provider') !== 'mock') {
            throw new InvalidOrderStateException('Mock payment simulation is disabled.');
        }

        if ($purchase->user_id !== $customer->id || ! $customer->isCustomer()) {
            throw new RuntimeException('Only the owning customer may simulate a mock payment.', 403);
        }

        if ($purchase->status !== TokenPurchaseStatus::PENDING) {
            throw new InvalidOrderStateException('Payment is no longer pending.');
        }

        AuditLog::create([
            'actor_id' => $customer->id,
            'action' => 'payment.mock_confirmed',
            'subject_type' => 'token_purchase',
            'subject_id' => $purchase->id,
            'reason' => 'Development mock payment confirmation invoked',
            'metadata' => ['success' => $success, 'reference' => $purchase->payment_reference],
        ]);

        $data = [
            'event_id' => 'mock_evt_'.Str::uuid()->toString(),
            'payment_reference' => $purchase->payment_reference,
            'status' => $success ? 'SUCCESSFUL' : 'FAILED',
            'failure_reason' => $success ? null : 'Simulated payment declined',
        ];
        $raw = json_encode($data) ?: '';

        return $this->handleWebhook(
            ['raw' => $raw, 'data' => $data],
            ['x-mapx-signature' => $provider->signPayload($data)],
        );
    }
}
