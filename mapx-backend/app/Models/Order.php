<?php

namespace App\Models;

use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    /** @use HasFactory<\Database\Factories\OrderFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'service_id',
        'custom_quotation_id',
        'assigned_to',
        'idempotency_key',
        'vehicle_info',
        'ecu_type',
        'notes',
        'file_path',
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
        'status',
        'token_cost',
        'reserved_tokens',
        'payment_status',
        'rejection_reason',
        'technical_notes',
        'completion_notes',
        'completed_at',
        'delivered_at',
        'delivered_by',
    ];

    protected $hidden = [
        'file_path',
        'result_file_path',
    ];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'payment_status' => OrderPaymentStatus::class,
            'token_cost' => 'integer',
            'reserved_tokens' => 'integer',
            'original_file_size' => 'integer',
            'result_file_size' => 'integer',
            'original_file_uploaded_at' => 'datetime',
            'result_file_uploaded_at' => 'datetime',
            'completed_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function customQuotation(): BelongsTo
    {
        return $this->belongsTo(CustomQuotation::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function deliveredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivered_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(OrderMessage::class)->orderBy('id');
    }

    public function hasOriginalFile(): bool
    {
        return ! empty($this->file_path);
    }

    public function hasResultFile(): bool
    {
        return ! empty($this->result_file_path);
    }
}
