<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('ecu_type', 120)->nullable()->after('vehicle_info');

            // Original ECU file metadata (path remains in existing `file_path` column).
            $table->string('original_filename')->nullable()->after('file_path');
            $table->unsignedBigInteger('original_file_size')->nullable()->after('original_filename');
            $table->string('original_file_mime', 120)->nullable()->after('original_file_size');
            $table->string('original_file_sha256', 64)->nullable()->after('original_file_mime');
            $table->timestamp('original_file_uploaded_at')->nullable()->after('original_file_sha256');

            // Processed result ECU file metadata (stored separately so original is preserved).
            $table->string('result_file_path', 500)->nullable()->after('original_file_uploaded_at');
            $table->string('result_filename')->nullable()->after('result_file_path');
            $table->unsignedBigInteger('result_file_size')->nullable()->after('result_filename');
            $table->string('result_file_mime', 120)->nullable()->after('result_file_size');
            $table->string('result_file_sha256', 64)->nullable()->after('result_file_mime');
            $table->timestamp('result_file_uploaded_at')->nullable()->after('result_file_sha256');

            // Processing notes & delivery tracking.
            $table->text('technical_notes')->nullable()->after('rejection_reason');
            $table->text('completion_notes')->nullable()->after('technical_notes');
            $table->timestamp('delivered_at')->nullable()->after('completed_at');
            $table->foreignId('delivered_by')->nullable()->after('delivered_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('delivered_by');
            $table->dropColumn([
                'ecu_type',
                'original_filename',
                'original_file_size',
                'original_file_mime',
                'original_file_sha256',
                'original_file_uploaded_at',
                'result_file_path',
                'result_filename',
                'result_file_size',
                'result_file_mime',
                'result_file_sha256',
                'result_file_uploaded_at',
                'technical_notes',
                'completion_notes',
                'delivered_at',
            ]);
        });
    }
};
