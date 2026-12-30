<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->integer('balance')->default(0);
            $table->integer('reserved_balance')->default(0);
            $table->integer('total_purchased')->default(0);
            $table->integer('total_spent')->default(0);
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE wallets ADD CONSTRAINT wallets_balance_non_negative CHECK (balance >= 0)');
            DB::statement('ALTER TABLE wallets ADD CONSTRAINT wallets_reserved_non_negative CHECK (reserved_balance >= 0)');
            DB::statement('ALTER TABLE wallets ADD CONSTRAINT wallets_totals_non_negative CHECK (total_purchased >= 0 AND total_spent >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wallets');
    }
};
