<?php

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;

class ServiceSeeder extends Seeder
{
    public function run(): void
    {
        $services = [
            ['name' => 'Stage 1', 'slug' => 'stage-1', 'description' => 'Economy / stock-compatible ECU remap.', 'category' => 'ECU Tuning', 'token_price' => 20],
            ['name' => 'Stage 2', 'slug' => 'stage-2', 'description' => 'Performance remap with supporting hardware.', 'category' => 'ECU Tuning', 'token_price' => 35],
            ['name' => 'Stage 3', 'slug' => 'stage-3', 'description' => 'High-performance remap and custom calibration.', 'category' => 'ECU Tuning', 'token_price' => 50],
            ['name' => 'Custom Service', 'slug' => 'custom-service', 'description' => 'Administrator-priced bespoke ECU work.', 'category' => 'Custom', 'token_price' => 25, 'is_custom' => true],
        ];

        foreach ($services as $service) {
            Service::updateOrCreate(['slug' => $service['slug']], [...$service, 'is_active' => true]);
        }
    }
}
