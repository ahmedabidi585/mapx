<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Enums\WalletTransactionType;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            TokenPackageSeeder::class,
            ServiceSeeder::class,
        ]);

        $admin = User::firstOrCreate(
            ['email' => 'admin@mapx.tn'],
            ['name' => 'MAP X Administrator', 'password' => Hash::make('password'), 'role' => UserRole::ADMIN],
        );

        User::firstOrCreate(
            ['email' => 'technician@mapx.tn'],
            [
                'name' => 'MAP X Technician',
                'password' => Hash::make('password'),
                'role' => UserRole::TECHNICIAN,
                'can_view_token_cost' => true,
            ],
        );

        $customer = User::firstOrCreate(
            ['email' => 'customer@mapx.tn'],
            ['name' => 'Demo Customer', 'password' => Hash::make('password'), 'role' => UserRole::CUSTOMER],
        );

        app(WalletService::class)->adjust(
            $admin,
            $customer->wallet,
            WalletTransactionType::ADMIN_CREDIT,
            120,
            'Demo seed credit for testing the order workflow',
            'demo-seed:customer-wallet',
        );
    }
}
