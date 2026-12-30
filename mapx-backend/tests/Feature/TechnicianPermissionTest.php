<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Services\TokenReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesMapXData;
use Tests\TestCase;

class TechnicianPermissionTest extends TestCase
{
    use CreatesMapXData, RefreshDatabase;

    public function test_technician_can_view_process_and_complete_assigned_order(): void
    {
        $admin = $this->makeAdmin();
        $customer = $this->makeCustomer();
        $technician = $this->makeTechnician();
        $service = $this->makeService(['token_price' => 20]);
        $this->credit($customer, 100);

        $order = app(TokenReservationService::class)->reserveForOrder($customer, ['service_id' => $service->id]);
        app(TokenReservationService::class)->assign($order, $technician, $admin);

        $this->actingAs($technician, 'sanctum')->getJson('/api/v1/orders')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.token_cost', 20);

        $this->actingAs($technician, 'sanctum')->postJson("/api/v1/orders/{$order->id}/start-processing")
            ->assertOk()->assertJsonPath('data.status', 'PROCESSING');

        $this->actingAs($technician, 'sanctum')->postJson("/api/v1/orders/{$order->id}/request-information", [
            'message' => 'Please upload the latest ECU dump.',
        ])->assertOk();

        $this->actingAs($technician, 'sanctum')->postJson("/api/v1/orders/{$order->id}/complete")
            ->assertOk()->assertJsonPath('data.status', 'COMPLETED');

        $this->assertSame(80, $customer->wallet->fresh()->balance);
        $this->assertSame(0, $customer->wallet->fresh()->reserved_balance);
    }

    public function test_technician_cannot_see_token_cost_when_not_permitted(): void
    {
        $admin = $this->makeAdmin();
        $customer = $this->makeCustomer();
        $technician = $this->makeTechnician(canSeeCost: false);
        $service = $this->makeService(['token_price' => 20]);
        $this->credit($customer, 100);

        $order = app(TokenReservationService::class)->reserveForOrder($customer, ['service_id' => $service->id]);
        app(TokenReservationService::class)->assign($order, $technician, $admin);

        $response = $this->actingAs($technician, 'sanctum')->getJson("/api/v1/orders/{$order->id}")
            ->assertOk()->assertJsonPath('data.can_see_token_cost', false);

        $this->assertArrayNotHasKey('token_cost', $response->json('data'));
        $this->assertArrayNotHasKey('reserved_tokens', $response->json('data'));
    }

    public function test_technician_is_blocked_from_financial_and_admin_operations(): void
    {
        $technician = $this->makeTechnician();
        $customer = $this->makeCustomer();
        $package = $this->makePackage();
        $service = $this->makeService();
        $walletId = $customer->wallet->id;

        $this->actingAs($technician, 'sanctum')->postJson('/api/v1/token-purchases', [
            'token_package_id' => $package->id,
            'idempotency_key' => 'tech-'.Str::uuid(),
        ])->assertForbidden();

        $this->actingAs($technician, 'sanctum')->postJson('/api/v1/orders', [
            'service_id' => $service->id,
        ])->assertForbidden();

        $this->actingAs($technician, 'sanctum')->postJson("/api/v1/admin/wallets/{$walletId}/adjust", [
            'type' => 'ADMIN_CREDIT', 'amount' => 10, 'reason' => 'Unauthorized credit',
        ])->assertForbidden();

        $this->actingAs($technician, 'sanctum')->postJson('/api/v1/admin/token-packages', [
            'name' => 'Hack', 'price' => 1, 'token_amount' => 1000,
        ])->assertForbidden();

        $this->actingAs($technician, 'sanctum')->putJson("/api/v1/admin/services/{$service->id}", [
            'token_price' => 0,
        ])->assertForbidden();

        $this->actingAs($technician, 'sanctum')->postJson('/api/v1/admin/quotations', [
            'user_id' => $customer->id, 'service_name' => 'Free', 'token_price' => 1,
        ])->assertForbidden();

        $this->actingAs($technician, 'sanctum')->getJson('/api/v1/admin/token-transactions')
            ->assertForbidden();

        $this->assertDatabaseMissing('token_purchases', ['user_id' => $technician->id]);
        $this->assertSame(0, $customer->wallet->fresh()->balance);
    }

    public function test_technician_cannot_reject_or_complete_unassigned_order(): void
    {
        $customer = $this->makeCustomer();
        $technician = $this->makeTechnician();
        $service = $this->makeService(['token_price' => 20]);
        $this->credit($customer, 100);

        $order = app(TokenReservationService::class)->reserveForOrder($customer, ['service_id' => $service->id]);

        $this->actingAs($technician, 'sanctum')->getJson("/api/v1/orders/{$order->id}")->assertForbidden();
        $this->actingAs($technician, 'sanctum')->postJson("/api/v1/orders/{$order->id}/complete")->assertForbidden();
        $this->actingAs($technician, 'sanctum')->postJson("/api/v1/orders/{$order->id}/reject", ['reason' => 'Nope'])
            ->assertForbidden();
    }
}
