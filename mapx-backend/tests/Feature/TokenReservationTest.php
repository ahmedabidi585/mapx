<?php

namespace Tests\Feature;

use App\Enums\WalletTransactionType;
use App\Models\Order;
use App\Services\TokenReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesMapXData;
use Tests\TestCase;

class TokenReservationTest extends TestCase
{
    use CreatesMapXData, RefreshDatabase;

    public function test_insufficient_balance_rejects_order_without_reservation(): void
    {
        $customer = $this->makeCustomer();
        $service = $this->makeService(['token_price' => 20]);
        $this->credit($customer, 10);

        $this->actingAs($customer, 'sanctum')->postJson('/api/v1/orders', [
            'service_id' => $service->id,
        ])->assertStatus(422)->assertJsonPath('required_tokens', 20)->assertJsonPath('available_tokens', 10);

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(10, $customer->wallet->fresh()->balance);
        $this->assertSame(0, $customer->wallet->fresh()->reserved_balance);
    }

    public function test_successful_order_reservation_locks_tokens_and_notifies_admin(): void
    {
        $admin = $this->makeAdmin();
        $customer = $this->makeCustomer();
        $service = $this->makeService(['token_price' => 20]);
        $this->credit($customer, 100);

        $response = $this->actingAs($customer, 'sanctum')->postJson('/api/v1/orders', [
            'service_id' => $service->id,
            'vehicle_info' => 'Renault Megane 1.5 dCi',
            'idempotency_key' => 'order-'.Str::uuid(),
        ])->assertCreated()->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.payment_status', 'RESERVED')
            ->assertJsonPath('data.token_cost', 20)
            ->assertJsonPath('data.reserved_tokens', 20);

        $orderId = $response->json('data.id');
        $wallet = $customer->wallet->fresh();
        $this->assertSame(80, $wallet->balance);
        $this->assertSame(20, $wallet->reserved_balance);
        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $wallet->id,
            'type' => WalletTransactionType::RESERVATION->value,
            'amount' => -20,
            'balance_before' => 100,
            'balance_after' => 80,
            'reserved_before' => 0,
            'reserved_after' => 20,
            'reference_type' => 'order',
            'reference_id' => $orderId,
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $admin->id,
            'type' => 'App\\Notifications\\NewOrderNotification',
        ]);
    }

    public function test_order_completion_permanently_debits_reserved_tokens(): void
    {
        $customer = $this->makeCustomer();
        $admin = $this->makeAdmin();
        $service = $this->makeService(['token_price' => 35]);
        $this->credit($customer, 100);

        $order = app(TokenReservationService::class)->reserveForOrder($customer, ['service_id' => $service->id]);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/orders/{$order->id}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'COMPLETED')
            ->assertJsonPath('data.payment_status', 'DEBITED');

        $wallet = $customer->wallet->fresh();
        $this->assertSame(65, $wallet->balance);
        $this->assertSame(0, $wallet->reserved_balance);
        $this->assertSame(35, $wallet->total_spent);
        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $wallet->id,
            'type' => WalletTransactionType::DEBIT->value,
            'amount' => -35,
            'balance_before' => 65,
            'balance_after' => 65,
            'reserved_before' => 35,
            'reserved_after' => 0,
        ]);
    }

    public function test_order_rejection_releases_reserved_tokens(): void
    {
        $customer = $this->makeCustomer();
        $admin = $this->makeAdmin();
        $service = $this->makeService(['token_price' => 20]);
        $this->credit($customer, 100);

        $order = app(TokenReservationService::class)->reserveForOrder($customer, ['service_id' => $service->id]);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/orders/{$order->id}/reject", ['reason' => 'Corrupted ECU file'])
            ->assertOk()
            ->assertJsonPath('data.status', 'REJECTED')
            ->assertJsonPath('data.payment_status', 'RELEASED');

        $wallet = $customer->wallet->fresh();
        $this->assertSame(100, $wallet->balance);
        $this->assertSame(0, $wallet->reserved_balance);
        $this->assertSame(0, $wallet->total_spent);
        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $wallet->id,
            'type' => WalletTransactionType::RELEASE->value,
            'amount' => 20,
            'balance_before' => 80,
            'balance_after' => 100,
        ]);
    }

    public function test_order_cancellation_releases_reserved_tokens_and_respects_cancellation_window(): void
    {
        $customer = $this->makeCustomer();
        $service = $this->makeService(['token_price' => 50]);
        $this->credit($customer, 100);

        $order = app(TokenReservationService::class)->reserveForOrder($customer, ['service_id' => $service->id]);

        $this->actingAs($customer, 'sanctum')
            ->postJson("/api/v1/orders/{$order->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'CANCELLED')
            ->assertJsonPath('data.payment_status', 'RELEASED');

        $this->assertSame(100, $customer->wallet->fresh()->balance);
        $this->assertSame(0, $customer->wallet->fresh()->reserved_balance);

        // Processing order past the cancellation window cannot be cancelled by the customer.
        config(['tokens.cancellation_window_hours' => 0]);
        $second = app(TokenReservationService::class)->reserveForOrder($customer, ['service_id' => $service->id]);
        $second->update(['status' => 'PROCESSING']);

        $this->actingAs($customer, 'sanctum')
            ->postJson("/api/v1/orders/{$second->id}/cancel")
            ->assertStatus(409);
    }

    public function test_double_deduction_and_double_release_are_prevented(): void
    {
        $customer = $this->makeCustomer();
        $admin = $this->makeAdmin();
        $service = $this->makeService(['token_price' => 20]);
        $this->credit($customer, 100);

        $completed = app(TokenReservationService::class)->reserveForOrder($customer, ['service_id' => $service->id]);
        app(TokenReservationService::class)->completeOrder($completed, $admin);
        app(TokenReservationService::class)->completeOrder($completed->fresh(), $admin);

        $wallet = $customer->wallet->fresh();
        $this->assertSame(80, $wallet->balance);
        $this->assertSame(0, $wallet->reserved_balance);
        $this->assertSame(20, $wallet->total_spent);
        $this->assertSame(1, $wallet->transactions()->where('type', WalletTransactionType::DEBIT)->count());

        $this->actingAs($customer, 'sanctum')->postJson("/api/v1/orders/{$completed->id}/cancel")->assertStatus(409);

        $rejected = app(TokenReservationService::class)->reserveForOrder($customer, ['service_id' => $service->id]);
        app(TokenReservationService::class)->rejectOrder($rejected, 'Invalid file', $admin);

        // Retrying the same ledger operation with the same key is idempotent.
        app(\App\Services\WalletService::class)->releaseReserved(
            $wallet->id,
            20,
            "order-release:{$rejected->id}",
        );

        $this->assertSame(1, $wallet->transactions()->where('type', WalletTransactionType::RELEASE)->count());
        $this->assertSame(80, $customer->wallet->fresh()->balance);
    }

    public function test_concurrent_orders_from_same_wallet_cannot_oversubscribe_balance(): void
    {
        $customer = $this->makeCustomer();
        $service = $this->makeService(['token_price' => 20]);
        $this->credit($customer, 30);

        $reservation = app(TokenReservationService::class);
        $first = null;
        $secondError = null;

        try {
            $first = $reservation->reserveForOrder($customer, [
                'service_id' => $service->id,
                'idempotency_key' => 'concurrent-first',
            ]);
            $reservation->reserveForOrder($customer, [
                'service_id' => $service->id,
                'idempotency_key' => 'concurrent-second',
            ]);
        } catch (\App\Exceptions\InsufficientTokenBalanceException $e) {
            $secondError = $e;
        }

        $this->assertNotNull($first);
        $this->assertNotNull($secondError, 'Second concurrent order must be rejected.');
        $this->assertSame(1, Order::query()->count());

        $wallet = $customer->wallet->fresh();
        $this->assertSame(10, $wallet->balance);
        $this->assertSame(20, $wallet->reserved_balance);
        $this->assertGreaterThanOrEqual(0, $wallet->balance);
        $this->assertSame(1, $wallet->transactions()->where('type', WalletTransactionType::RESERVATION)->count());
    }

    public function test_postgresql_row_locking_prevents_simultaneous_wallet_mutations(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL-specific row-level locking test; run with DB_CONNECTION=pgsql.');
        }

        $customer = $this->makeCustomer();
        $wallet = $this->credit($customer, 100);

        config(['database.connections.pgsql_test_second' => config('database.connections.pgsql')]);
        $second = DB::connection('pgsql_test_second');

        DB::beginTransaction();
        DB::table('wallets')->where('id', $wallet->id)->lockForUpdate()->first();

        try {
            $this->expectException(\Illuminate\Database\QueryException::class);
            $second->table('wallets')->where('id', $wallet->id)->lockForUpdate()->first();
        } finally {
            DB::rollBack();
        }
    }

    public function test_order_quote_returns_backend_cost_and_remaining_balance(): void
    {
        $customer = $this->makeCustomer();
        $service = $this->makeService(['token_price' => 35]);
        $this->credit($customer, 40);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/orders/quote', ['service_id' => $service->id])
            ->assertOk()
            ->assertJsonPath('data.token_cost', 35)
            ->assertJsonPath('data.available_tokens', 40)
            ->assertJsonPath('data.estimated_remaining', 5)
            ->assertJsonPath('data.sufficient', true);
    }
}
