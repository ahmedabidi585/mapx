<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    protected $fillable = [
        'token_purchase_id',
        'user_id',
        'invoice_number',
        'amount',
        'currency',
        'tokens',
        'status',
        'pdf_path',
        'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'tokens' => 'integer',
            'issued_at' => 'datetime',
        ];
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(TokenPurchase::class, 'token_purchase_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
