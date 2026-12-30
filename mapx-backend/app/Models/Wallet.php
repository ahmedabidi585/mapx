<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Wallet extends Model
{
    /** @use HasFactory<\Database\Factories\WalletFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'balance',
        'reserved_balance',
        'total_purchased',
        'total_spent',
    ];

    protected function casts(): array
    {
        return [
            'balance' => 'integer',
            'reserved_balance' => 'integer',
            'total_purchased' => 'integer',
            'total_spent' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class)->latest('id');
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(TokenPurchase::class);
    }

    public function getTotalTokensAttribute(): int
    {
        return $this->balance + $this->reserved_balance;
    }
}
