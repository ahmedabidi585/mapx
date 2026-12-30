<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\WalletTransactionType;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Service;
use App\Models\TokenPurchase;
use App\Services\TokenPurchaseService;
use App\Services\TokenReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LogicException;
use Tests\Concerns\CreatesMapXData;
use Tests\TestCase;

class AdminWalletTest extends TestCase
{
    use CreatesMapXData, RefreshDatabase;

    public function test_customers_and_technicians_cannot_modify_wallet_balances(): void
    {
        $admin = $this->makeAdmin();
        $customer = $this->makeCustomer();
        $technician = $this->makeTechnician();
        $this->credit($customer, 50);
        $wallet = $customer->wallet;

        $this->postJson("/api/v1/admin/wallets/{$wallet->id}/adjust", [
            'type' => WalletTransactionType::ADMIN_CREDIT->value,
            'amount' => 1000,
            'reason' => 'Anonymous credit',
        ])->assertUnauthorized();

        foreach ([$customer, $technician] as $unauthorized) {
            $this->actingAs($unauthorized, 'sanctum')->postJson("/api/v1/admin/wallets/{$wallet->id}/adjust", [
                'type' => WalletTransactionType::ADMIN_CREDIT->value,
                'amount' => 1000,
                'reason' => 'Unauthorized self credit',
            ])->assertForbidden();
        }

        $this->assertSame(50, $wallet->fresh()->balance);
        $this->assertSame(0, AuditLog::query()->where('action', 'wallet.adjust')->count());
        $this->assertTrue($admin->isAdmin());
    }

    public function test_admin_adjustment_requires_reason_and_creates_audit_log(): void
    {
        $admin = $this->makeAdmin();
        $customer = $this->makeCustomer();
        $wallet = $this->credit($customer, 50);

        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/wallets/{$wallet->id}/adjust", [
            'type' => WalletTransactionType::ADMIN_CREDIT->value,
            'amount' => 25,
        ])->assertStatus(422);

        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/wallets/{$wallet->id}/adjust", [
            'type' => WalletTransactionType::ADMIN_CREDIT->value,
            'amount' => 25,
            'reason' => 'Goodwill compensation for delayed order',
            'idempotency_key' => 'adjust-'.Str::uuid(),
        ])->assertCreated()->assertJsonPath('wallet.balance', 75);

        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $wallet->id,
            'type' => WalletTransactionType::ADMIN_CREDIT->value,
            'amount' => 25,
            'balance_before' => 50,
            'balance_after' => 75,
            'performed_by' => $admin->id,
            'description' => 'Goodwill compensation for delayed order',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'wallet.adjust',
            'subject_type' => 'wallet',
            'subject_id' => $wallet->id,
            'reason' => 'Goodwill compensation for delayed order',
        ]);

        // Direct balance edits must not occur outside the service; no updated_at on ledger.
        $this->assertNull($wallet->transactions()->first()->updated_at);
    }

    public function test_admin_debit_cannot_make_balance_negative(): void
    {
        $admin = $this->makeAdmin();
        $customer = $this->makeCustomer();
        $wallet = $this->credit($customer, 20);

        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/wallets/{$wallet->id}/adjust", [
            'type' => WalletTransactionType::ADMIN_DEBIT->value,
            'amount' => 50,
            'reason' => 'Incorrect debit attempt',
        ])->assertStatus(422);

        $this->assertSame(20, $wallet->fresh()->balance);
    }

    public function test_completed_order_refund_requires_explicit_admin_approval(): void
    {
        $admin = $this->makeAdmin();
        $customer = $this->makeCustomer();
        $service = $this->makeService(['token_price' => 20]);
        $this->credit($customer, 100);

        $order = app(TokenReservationService::class)->reserveForOrder($customer, ['service_id' => $service->id]);
        app(TokenReservationService::class)->completeOrder($order, $admin);
        $wallet = $customer->wallet->fresh();

        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/wallets/{$wallet->id}/adjust", [
            'type' => WalletTransactionType::REFUND->value,
            'amount' => 20,
            'reason' => 'Exceptional refund after manager review',
            'reference_type' => 'order',
            'reference_id' => $order->id,
        ])->assertStatus(422);

        $this->assertSame(80, $wallet->fresh()->balance);

        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/admin/wallets/{$wallet->id}/adjust", [
            'type' => WalletTransactionType::REFUND->value,
            'amount' => 20,
            'reason' => 'Exceptional refund after manager review',
            'reference_type' => 'order',
            'reference_id' => $order->id,
            'approved' => true,
        ])->assertCreated()->assertJsonPath('wallet.balance', 100);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'wallet.adjust',
            'reason' => 'Exceptional refund after manager review',
        ]);
    }

    public function test_admin_can_manage_packages_and_services(): void
    {
        $admin = $this->makeAdmin();
        $customer = $this->makeCustomer();

        $package = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/admin/token-packages', [
            'name' => 'VIP', 'price' => 1000, 'token_amount' => 1000, 'bonus_tokens' => 500,
        ])->assertCreated()->json('data');

        $this->actingAs($admin, 'sanctum')->putJson("/api/v1/admin/token-packages/{$package['id']}", [
            'price' => 900, 'bonus_tokens' => 600,
        ])->assertOk()->assertJsonPath('data.price', 900);

        $this->actingAs($customer, 'sanctum')->getJson('/api/v1/token-packages')
            ->assertOk()->assertJsonFragment(['name' => 'VIP']);

        $this->actingAs($admin, 'sanctum')->deleteJson("/api/v1/admin/token-packages/{$package['id']}")
            ->assertOk()->assertJsonPath('data.is_active', false);

        $this->actingAs($customer, 'sanctum')->getJson('/api/v1/token-packages')
            ->assertOk()->assertJsonMissing(['name' => 'VIP']);

        $service = $this->makeService();
        $this->actingAs($admin, 'sanctum')->putJson("/api/v1/admin/services/{$service->id}", [
            'token_price' => 42, 'is_active' => false,
        ])->assertOk()->assertJsonPath('data.token_price', 42)->assertJsonPath('data.is_active', false);
    }

    public function test_admin_dashboard_stats_transactions_filters_and_csv_export(): void
    {
        $admin = $this->makeAdmin();
        $customer = $this->makeCustomer();
        $package = $this->makePackage(['price' => 100, 'token_amount' => 100, 'bonus_tokens' => 10]);
        $service = $this->makeService(['token_price' => 20]);

        $purchase = $this->actingAs($customer, 'sanctum')->postJson('/api/v1/token-purchases', [
            'token_package_id' => $package->id,
            'idempotency_key' => 'stats-'.Str::uuid(),
        ])->assertCreated()->json('data');
        $signed = $this->signedWebhook(TokenPurchase::findOrFail($purchase['id']));
        $this->postJson('/api/v1/payments/webhook', $signed['data'], $signed['headers'])->assertOk();

        $order = app(TokenReservationService::class)->reserveForOrder($customer, ['service_id' => $service->id]);
        app(TokenReservationService::class)->completeOrder($order, $admin);

        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('stats.total_tokens_sold', 110)
            ->assertJsonPath('stats.total_tokens_spent', 20)
            ->assertJsonPath('stats.total_tokens_reserved', 0)
            ->assertJsonPath('stats.total_tokens_in_wallets', 90)
            ->assertJsonPath('stats.revenue', 100);

        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/token-transactions?type=DEBIT')
            ->assertOk()->assertJsonCount(1, 'data');

        $csv = $this->actingAs($admin, 'sanctum')->get('/api/v1/admin/token-transactions?format=csv');
        $csv->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');

        ob_start();
        $csv->sendContent();
        $csvContent = ob_get_clean();

        $this->assertStringContainsString('PURCHASE', $csvContent);
        $this->assertStringContainsString('DEBIT', $csvContent);

        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/wallets/'.$customer->wallet->id)
            ->assertOk()->assertJsonPath('data.balance', 90);
    }

    public function test_ledger_entries_are_immutable(): void
    {
        $customer = $this->makeCustomer();
        $this->credit($customer, 10);
        $transaction = $customer->wallet->transactions()->firstOrFail();

        try {
            $transaction->update(['amount' => 999]);
            $this->fail('Ledger entry should not be updatable.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        try {
            $transaction->delete();
            $this->fail('Ledger entry should not be deletable.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }
    }
}
