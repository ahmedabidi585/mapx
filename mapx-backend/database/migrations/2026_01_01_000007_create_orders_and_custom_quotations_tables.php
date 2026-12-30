<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('service_name');
            $table->text('description')->nullable();
            $table->unsignedInteger('token_price');
            $table->string('status', 20)->default('PENDING')->index();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('custom_quotation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('idempotency_key')->unique();
            $table->string('vehicle_info')->nullable();
            $table->text('notes')->nullable();
            $table->string('file_path')->nullable();
            $table->string('status', 24)->default('PENDING')->index();
            $table->unsignedInteger('token_cost')->default(0);
            $table->unsignedInteger('reserved_tokens')->default(0);
            $table->string('payment_status', 24)->default('PENDING')->index();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['assigned_to', 'status']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_token_cost_non_negative CHECK (token_cost >= 0 AND reserved_tokens >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
        Schema::dropIfExists('custom_quotations');
    }
};
