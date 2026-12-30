<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('token_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $table->foreignId('token_package_id')->constrained()->restrictOnDelete();
            $table->string('provider', 32);
            $table->string('payment_reference')->unique();
            $table->string('idempotency_key')->unique();
            $table->unsignedInteger('amount');
            $table->string('currency', 8)->default('TND');
            $table->unsignedInteger('token_amount');
            $table->unsignedInteger('bonus_tokens')->default(0);
            $table->unsignedInteger('total_tokens');
            $table->string('status', 24)->default('PENDING')->index();
            $table->string('checkout_url')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('token_purchase_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('invoice_number')->unique();
            $table->unsignedInteger('amount');
            $table->string('currency', 8)->default('TND');
            $table->unsignedInteger('tokens');
            $table->string('status', 16)->default('ISSUED');
            $table->string('pdf_path')->nullable();
            $table->timestamp('issued_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('token_purchases');
    }
};
