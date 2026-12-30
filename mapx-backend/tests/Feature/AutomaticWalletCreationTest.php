<?php

namespace Tests\Feature;

use App\Enums\WalletTransactionType;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesMapXData;
use Tests\TestCase;

class AutomaticWalletCreationTest extends TestCase
{
    use CreatesMapXData, RefreshDatabase;

    public function test_wallet_is_created_automatically_on_registration_with_zero_balance(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'New Customer',
            'email' => 'new@mapx.tn',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertCreated()->assertJsonPath('wallet.balance', 0);

        $user = User::query()->where('email', 'new@mapx.tn')->firstOrFail();

        $this->assertDatabaseHas('wallets', [
            'user_id' => $user->id,
            'balance' => 0,
            'reserved_balance' => 0,
            'total_purchased' => 0,
            'total_spent' => 0,
        ]);
        $this->assertSame(0, $user->wallet->transactions()->count());
    }

    public function test_model_creation_always_provisions_a_wallet(): void
    {
        $admin = $this->makeAdmin();
        $technician = $this->makeTechnician();

        $this->assertInstanceOf(Wallet::class, $admin->fresh()->wallet);
        $this->assertInstanceOf(Wallet::class, $technician->fresh()->wallet);
    }

    public function test_configurable_registration_bonus_is_credited_as_bonus_transaction(): void
    {
        config(['tokens.registration_bonus_enabled' => true, 'tokens.registration_bonus_tokens' => 15]);

        $user = $this->makeCustomer();

        $this->assertSame(15, $user->wallet->balance);
        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $user->wallet->id,
            'type' => WalletTransactionType::BONUS->value,
            'amount' => 15,
            'balance_before' => 0,
            'balance_after' => 15,
        ]);
    }

    public function test_wallet_is_displayed_in_authenticated_me_endpoint(): void
    {
        $customer = $this->makeCustomer();

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('wallet.balance', 0)
            ->assertJsonPath('user.role', 'customer');
    }
}
