<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('token_packages', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('price');
            $table->unsignedInteger('token_amount');
            $table->unsignedInteger('bonus_tokens')->default(0);
            $table->string('currency', 8)->default('TND');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE token_packages ADD CONSTRAINT token_packages_positive_tokens CHECK (token_amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('token_packages');
    }
};
