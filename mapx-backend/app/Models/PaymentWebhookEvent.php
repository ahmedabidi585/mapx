<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentWebhookEvent extends Model
{
    public const CREATED_AT = 'processed_at';
    public const UPDATED_AT = null;

    protected $fillable = [
        'event_id',
        'provider',
        'payment_reference',
        'status',
        'signature_hash',
        'processed_at',
    ];
}
