<?php

namespace Tests\Feature;

use App\Enums\TokenPurchaseStatus;
use App\Enums\WalletTransactionType;
use App\Models\Invoice;
use App\Models\TokenPurchase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesMapXData;
use Tests\TestCase;

class TokenPurchaseTest extends TestCase
{
    use CreatesMapXData, RefreshDatabase;

    public function test_purchase_creates_pending_payment_without_crediting_wallet(): void
    {
        $customer = $this->makeCustomer();
        $package = $this->makePackage(['price' => 100, 'token_amount' => 100, 'bonus_tokens' => 10]);

        $response = $this->actingAs($customer, 'sanctum')->postJson('/api/v1/token-purchases', [
            'token_package_id' => $package->id,
            'idempotency_key' => 'purchase-'.Str::uuid(),
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.total_tokens', 110)
            ->assertJsonStructure(['checkout_url']);

        $this->assertSame(0, $customer->wallet->fresh()->balance);
        $this->assertDatabaseHas('token_purchases', [
            'user_id' => $customer->id,
            'status' => TokenPurchaseStatus::PENDING->value,
        ]);
    }

    public function test_confirmed_webhook_credits_wallet_creates_transaction_invoice_and_notifies(): void
    {
        $customer = $this->makeCustomer();
        $package = $this->makePackage();
        $purchase = $this->actingAs($customer, 'sanctum')->postJson('/api/v1/token-purchases', [
            'token_package_id' => $package->id,
            'idempotency_key' => 'purchase-'.Str::uuid(),
        ])->assertCreated()->json('data');

        $purchaseModel = TokenPurchase::findOrFail($purchase['id']);
        $signed = $this->signedWebhook($purchaseModel, 'SUCCESSFUL');

        $this->postJson('/api/v1/payments/webhook', $signed['data'], $signed['headers'])
            ->assertOk()
            ->assertJsonPath('data.status', 'SUCCEEDED');

        $wallet = $customer->wallet->fresh();
        $this->assertSame(110, $wallet->balance);
        $this->assertSame(110, $wallet->total_purchased);
        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $wallet->id,
            'type' => WalletTransactionType::PURCHASE->value,
            'amount' => 110,
            'balance_before' => 0,
            'balance_after' => 110,
            'idempotency_key' => "purchase:{$purchaseModel->id}",
        ]);
        $this->assertDatabaseHas('invoices', [
            'token_purchase_id' => $purchaseModel->id,
            'tokens' => 110,
            'amount' => 100,
        ]);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $customer->id, 'type' => 'App\\Notifications\\TokensCredited']);
    }

    public function test_failed_payment_does_not_credit_wallet(): void
    {
        $customer = $this->makeCustomer();
        $package = $this->makePackage();
        $purchase = $this->actingAs($customer, 'sanctum')->postJson('/api/v1/token-purchases', [
            'token_package_id' => $package->id,
            'idempotency_key' => 'purchase-'.Str::uuid(),
        ])->assertCreated()->json('data');

        $signed = $this->signedWebhook(TokenPurchase::findOrFail($purchase['id']), 'FAILED');

        $this->postJson('/api/v1/payments/webhook', $signed['data'], $signed['headers'])->assertOk();

        $this->assertSame(0, $customer->wallet->fresh()->balance);
        $this->assertDatabaseHas('token_purchases', ['id' => $purchase['id'], 'status' => 'FAILED']);
        $this->assertDatabaseMissing('invoices', ['token_purchase_id' => $purchase['id']]);
        $this->assertSame(0, $customer->wallet->transactions()->count());
    }

    public function test_duplicate_payment_webhook_never_double_credits(): void
    {
        $customer = $this->makeCustomer();
        $package = $this->makePackage();
        $purchase = $this->actingAs($customer, 'sanctum')->postJson('/api/v1/token-purchases', [
            'token_package_id' => $package->id,
            'idempotency_key' => 'purchase-'.Str::uuid(),
        ])->assertCreated()->json('data');

        $model = TokenPurchase::findOrFail($purchase['id']);
        $signed = $this->signedWebhook($model, 'SUCCESSFUL', 'evt_same');

        $this->postJson('/api/v1/payments/webhook', $signed['data'], $signed['headers'])->assertOk();
        // Same event ID replayed
        $this->postJson('/api/v1/payments/webhook', $signed['data'], $signed['headers'])->assertOk();
        // Different event ID for the same payment reference
        $signedAgain = $this->signedWebhook($model, 'SUCCESSFUL', 'evt_different');
        $this->postJson('/api/v1/payments/webhook', $signedAgain['data'], $signedAgain['headers'])->assertOk();

        $this->assertSame(110, $customer->wallet->fresh()->balance);
        $this->assertSame(1, $customer->wallet->transactions()->count());
        $this->assertSame(1, Invoice::query()->where('token_purchase_id', $model->id)->count());
    }

    public function test_invalid_webhook_signature_is_rejected_and_never_credits(): void
    {
        $customer = $this->makeCustomer();
        $package = $this->makePackage();
        $purchase = $this->actingAs($customer, 'sanctum')->postJson('/api/v1/token-purchases', [
            'token_package_id' => $package->id,
            'idempotency_key' => 'purchase-'.Str::uuid(),
        ])->assertCreated()->json('data');

        $signed = $this->signedWebhook(TokenPurchase::findOrFail($purchase['id']), 'SUCCESSFUL');

        $this->postJson('/api/v1/payments/webhook', $signed['data'], ['X-MAPX-Signature' => 'invalid'])
            ->assertUnauthorized();

        // Forged frontend "success" without signature
        $this->postJson('/api/v1/payments/webhook', $signed['data'])
            ->assertUnauthorized();

        $this->assertSame(0, $customer->wallet->fresh()->balance);
        $this->assertDatabaseHas('token_purchases', ['id' => $purchase['id'], 'status' => 'PENDING']);
    }

    public function test_frontend_success_flag_cannot_credit_wallet(): void
    {
        $customer = $this->makeCustomer();
        $package = $this->makePackage();

        $this->actingAs($customer, 'sanctum')->postJson('/api/v1/token-purchases', [
            'token_package_id' => $package->id,
            'idempotency_key' => 'purchase-'.Str::uuid(),
            'status' => 'SUCCEEDED',
            'paid' => true,
            'total_tokens' => 9999,
        ])->assertCreated();

        $this->assertSame(0, $customer->wallet->fresh()->balance);
    }

    public function test_mock_confirm_uses_signed_webhook_path_and_invoice_is_downloadable(): void
    {
        $customer = $this->makeCustomer();
        $other = $this->makeCustomer();
        $package = $this->makePackage();
        $purchase = $this->actingAs($customer, 'sanctum')->postJson('/api/v1/token-purchases', [
            'token_package_id' => $package->id,
            'idempotency_key' => 'purchase-'.Str::uuid(),
        ])->assertCreated()->json('data');

        $this->actingAs($customer, 'sanctum')
            ->postJson("/api/v1/token-purchases/{$purchase['id']}/mock-complete", ['success' => true])
            ->assertOk()
            ->assertJsonPath('data.status', 'SUCCEEDED');

        $this->assertSame(110, $customer->wallet->fresh()->balance);

        $this->actingAs($customer, 'sanctum')
            ->getJson("/api/v1/token-purchases/{$purchase['id']}/invoice")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($other, 'sanctum')
            ->getJson("/api/v1/token-purchases/{$purchase['id']}/invoice")
            ->assertForbidden();
    }
}
