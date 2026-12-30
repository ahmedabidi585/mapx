<?php

namespace App\Models;

use App\Enums\TokenPurchaseStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TokenPurchase extends Model
{
    /** @use HasFactory<\Database\Factories\TokenPurchaseFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'wallet_id',
        'token_package_id',
        'provider',
        'payment_reference',
        'idempotency_key',
        'amount',
        'currency',
        'token_amount',
        'bonus_tokens',
        'total_tokens',
        'status',
        'checkout_url',
        'failure_reason',
        'paid_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'token_amount' => 'integer',
            'bonus_tokens' => 'integer',
            'total_tokens' => 'integer',
            'status' => TokenPurchaseStatus::class,
            'paid_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(TokenPackage::class, 'token_package_id');
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }
}
