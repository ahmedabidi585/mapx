<?php

namespace Tests\Feature;

use App\Enums\WalletTransactionType;
use App\Models\Order;
use App\Models\TokenPurchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesMapXData;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use CreatesMapXData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('order_files');
        config(['files.disk' => 'order_files']);
    }

    public function test_api_responses_include_security_headers(): void
    {
        $response = $this->getJson('/api/v1/public/services')->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Cross-Origin-Resource-Policy', 'same-site');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_client_cannot_inject_another_customers_file_path_when_creating_order(): void
    {
        $victim = $this->makeCustomer();
        $attacker = $this->makeCustomer();
        $service = $this->makeService(['token_price' => 20]);
        $this->credit($victim, 100);
        $this->credit($attacker, 100);

        $victimOrderId = (int) $this->actingAs($victim, 'sanctum')->post('/api/v1/orders', [
            'service_id' => $service->id,
            'original_file' => UploadedFile::fake()->create('victim_secret.bin', 256),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        $victimPath = Order::findOrFail($victimOrderId)->file_path;
        $this->assertNotNull($victimPath);

        $attackerOrderId = (int) $this->actingAs($attacker, 'sanctum')->postJson('/api/v1/orders', [
            'service_id' => $service->id,
            'file_path' => $victimPath,
        ])->assertCreated()->json('data.id');

        $attackerOrder = Order::findOrFail($attackerOrderId);
        $this->assertNull($attackerOrder->file_path);

        $this->actingAs($attacker, 'sanctum')
            ->get("/api/v1/orders/{$attackerOrderId}/files/original")
            ->assertNotFound();
    }

    public function test_registration_enforces_password_strength_and_normalizes_email(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Weak Pass',
            'email' => 'weak@mapx.tn',
            'password' => '12345678',
            'password_confirmation' => '12345678',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);

        $token = (string) $this->postJson('/api/v1/auth/register', [
            'name' => 'Case User',
            'email' => '  CaseUser@MAPX.TN  ',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
        ])->assertCreated()->assertJsonPath('user.email', 'caseuser@mapx.tn')->json('token');

        $this->assertStringContainsString('|mapx_', $token);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.registered']);
    }

    public function test_login_is_rate_limited_and_failed_attempts_are_audited(): void
    {
        $customer = $this->makeCustomer();

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => $customer->email,
                'password' => 'WrongPassword99',
            ])->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => $customer->email,
            'password' => 'WrongPassword99',
        ])->assertStatus(429);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.login_failed',
            'subject_id' => $customer->id,
        ]);
    }

    public function test_change_password_revokes_other_sessions_and_logout_all_revokes_every_token(): void
    {
        $user = User::factory()->create([
            'email' => 'sec@mapx.tn',
            'password' => 'OldPass1234',
        ]);

        $tokenA = $user->createToken('device-a')->plainTextToken;
        $tokenB = $user->createToken('device-b')->plainTextToken;
        $this->assertStringContainsString('|mapx_', $tokenA);
        $this->assertStringContainsString('|mapx_', $tokenB);

        $this->withToken($tokenA)->postJson('/api/v1/auth/change-password', [
            'current_password' => 'WrongCurrent1',
            'password' => 'NewPass5678',
            'password_confirmation' => 'NewPass5678',
        ])->assertStatus(422);

        $this->withToken($tokenA)->postJson('/api/v1/auth/change-password', [
            'current_password' => 'OldPass1234',
            'password' => 'NewPass5678',
            'password_confirmation' => 'NewPass5678',
        ])->assertOk();

        // Device B token was revoked; only device A remains.
        $this->assertSame(1, $user->tokens()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password_changed', 'actor_id' => $user->id]);

        $this->withToken($tokenA)->postJson('/api/v1/auth/logout-all')->assertOk();
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_customer_cannot_complete_or_request_info_on_their_own_order(): void
    {
        $customer = $this->makeCustomer();
        $service = $this->makeService(['token_price' => 20]);
        $this->credit($customer, 100);

        $orderId = (int) $this->actingAs($customer, 'sanctum')->postJson('/api/v1/orders', [
            'service_id' => $service->id,
        ])->assertCreated()->json('data.id');

        $this->actingAs($customer, 'sanctum')
            ->postJson("/api/v1/orders/{$orderId}/complete")
            ->assertForbidden();

        $this->actingAs($customer, 'sanctum')
            ->postJson("/api/v1/orders/{$orderId}/request-information", ['message' => 'Trying to spoof'])
            ->assertForbidden();
    }

    public function test_mock_payment_is_disabled_in_production_environment(): void
    {
        $customer = $this->makeCustomer();
        $package = $this->makePackage();
        $purchase = TokenPurchase::findOrFail(
            $this->actingAs($customer, 'sanctum')->postJson('/api/v1/token-purchases', [
                'token_package_id' => $package->id,
                'idempotency_key' => 'prod-test-'.Str::uuid(),
            ])->assertCreated()->json('data.id')
        );

        $originalEnv = app()['env'];
        app()['env'] = 'production';
        config(['tokens.allow_mock_in_production' => false]);

        try {
            $this->actingAs($customer, 'sanctum')
                ->postJson("/api/v1/token-purchases/{$purchase->id}/mock-complete", ['success' => true])
                ->assertStatus(409);
        } finally {
            app()['env'] = $originalEnv;
        }

        $this->assertSame(0, $customer->wallet->fresh()->balance);
    }

    public function test_csv_export_neutralizes_formula_injection(): void
    {
        $admin = $this->makeAdmin();
        $customer = $this->makeCustomer();

        app(\App\Services\WalletService::class)->adjust(
            $admin,
            $customer->wallet,
            WalletTransactionType::ADMIN_CREDIT,
            10,
            '=CMD("calc") malicious note',
            'csv-sec-test-1',
        );

        $response = $this->actingAs($admin, 'sanctum')
            ->get('/api/v1/admin/token-transactions?format=csv')
            ->assertOk();

        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=CMD(", $csv);
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
