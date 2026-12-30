<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TokenPackage extends Model
{
    /** @use HasFactory<\Database\Factories\TokenPackageFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'price',
        'token_amount',
        'bonus_tokens',
        'currency',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'token_amount' => 'integer',
            'bonus_tokens' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive($query): void
    {
        $query->where('is_active', true);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(TokenPurchase::class);
    }

    public function getTotalTokensAttribute(): int
    {
        return $this->token_amount + $this->bonus_tokens;
    }
}
