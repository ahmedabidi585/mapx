<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $table->string('type', 32);
            $table->integer('amount');
            $table->integer('balance_before');
            $table->integer('balance_after');
            $table->integer('reserved_before')->default(0);
            $table->integer('reserved_after')->default(0);
            $table->string('reference_type', 64)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('idempotency_key')->nullable();
            $table->text('description')->nullable();
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            // Intentionally no updated_at: the ledger is append-only and immutable.

            $table->index(['wallet_id', 'created_at']);
            $table->index(['type', 'created_at']);
            $table->index(['reference_type', 'reference_id']);
            $table->unique(['wallet_id', 'idempotency_key']);
        });

        if (DB::getDriverName() === 'pgsql') {
            // Defensive, database-level immutability of the financial ledger.
            DB::statement(<<<'SQL'
                CREATE OR REPLACE FUNCTION mapx_prevent_ledger_mutation()
                RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'wallet_transactions is an immutable ledger';
                END;
                $$ LANGUAGE plpgsql;
            SQL);
            DB::statement(<<<'SQL'
                CREATE TRIGGER wallet_transactions_immutable
                BEFORE UPDATE OR DELETE ON wallet_transactions
                FOR EACH ROW EXECUTE FUNCTION mapx_prevent_ledger_mutation();
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP TRIGGER IF EXISTS wallet_transactions_immutable ON wallet_transactions');
            DB::statement('DROP FUNCTION IF EXISTS mapx_prevent_ledger_mutation()');
        }

        Schema::dropIfExists('wallet_transactions');
    }
};
