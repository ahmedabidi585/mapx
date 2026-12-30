<?php

namespace Database\Seeders;

use App\Models\TokenPackage;
use Illuminate\Database\Seeder;

class TokenPackageSeeder extends Seeder
{
    public function run(): void
    {
        $packages = [
            ['name' => 'Starter', 'description' => 'Ideal for trying a single ECU stage.', 'price' => 50, 'token_amount' => 50, 'bonus_tokens' => 0],
            ['name' => 'Basic', 'description' => 'Great value for one full stage plus extras.', 'price' => 100, 'token_amount' => 100, 'bonus_tokens' => 10],
            ['name' => 'Pro', 'description' => 'For tuners handling multiple vehicles.', 'price' => 200, 'token_amount' => 200, 'bonus_tokens' => 40],
            ['name' => 'Business', 'description' => 'Maximum bonus for workshops and fleets.', 'price' => 500, 'token_amount' => 500, 'bonus_tokens' => 150],
        ];

        foreach ($packages as $package) {
            TokenPackage::updateOrCreate(
                ['name' => $package['name']],
                [...$package, 'currency' => config('tokens.currency', 'TND'), 'is_active' => true],
            );
        }
    }
}
