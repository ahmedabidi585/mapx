<?php

namespace Tests\Concerns;

use App\Enums\UserRole;
use App\Enums\WalletTransactionType;
use App\Models\Service;
use App\Models\TokenPackage;
use App\Models\TokenPurchase;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Payments\MockPaymentProvider;
use App\Services\WalletService;
use Illuminate\Support\Str;

trait CreatesMapXData
{
    protected function makeUser(UserRole $role = UserRole::CUSTOMER, array $attributes = []): User
    {
        return User::factory()->create([
            'role' => $role,
            'can_view_token_cost' => $role === UserRole::TECHNICIAN,
            ...$attributes,
        ]);
    }

    protected function makeCustomer(): User
    {
        return $this->makeUser(UserRole::CUSTOMER);
    }

    protected function makeAdmin(): User
    {
        return $this->makeUser(UserRole::ADMIN);
    }

    protected function makeTechnician(bool $canSeeCost = true): User
    {
        return $this->makeUser(UserRole::TECHNICIAN, ['can_view_token_cost' => $canSeeCost]);
    }

    protected function makePackage(array $attributes = []): TokenPackage
    {
        return TokenPackage::create([
            'name' => 'Test Package',
            'description' => 'For tests',
            'price' => 100,
            'token_amount' => 100,
            'bonus_tokens' => 10,
            'currency' => 'TND',
            'is_active' => true,
            ...$attributes,
        ]);
    }

    protected function makeService(array $attributes = []): Service
    {
        return Service::create([
            'name' => 'Stage 1',
            'slug' => 'stage-1-'.Str::lower(Str::random(6)),
            'token_price' => 20,
            'is_active' => true,
            ...$attributes,
        ]);
    }

    protected function credit(User $customer, int $amount): Wallet
    {
        $wallet = $customer->wallet ?? app(WalletService::class)->createForUser($customer);

        app(WalletService::class)->creditAvailable(
            $wallet,
            $amount,
            WalletTransactionType::ADMIN_CREDIT,
            'test-credit:'.Str::uuid()->toString(),
            ['description' => 'Test setup credit'],
        );

        return $wallet->refresh();
    }

    /**
     * Build a HMAC-signed mock provider webhook payload.
     *
     * @return array{raw:string,data:array<string,mixed>,headers:array<string,string>}
     */
    protected function signedWebhook(TokenPurchase $purchase, string $status = 'SUCCESSFUL', ?string $eventId = null): array
    {
        $provider = app(MockPaymentProvider::class);
        $data = [
            'event_id' => $eventId ?? 'evt_'.Str::uuid()->toString(),
            'payment_reference' => $purchase->payment_reference,
            'status' => $status,
            'failure_reason' => $status === 'FAILED' ? 'Card declined' : null,
        ];
        $raw = json_encode($data);

        return [
            'raw' => $raw,
            'data' => $data,
            'headers' => ['X-MAPX-Signature' => $provider->signPayload($data)],
        ];
    }
}
