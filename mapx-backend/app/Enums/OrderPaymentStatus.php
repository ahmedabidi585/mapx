<?php

namespace App\Enums;

enum OrderPaymentStatus: string
{
    case PENDING = 'PENDING';
    case RESERVED = 'RESERVED';
    case DEBITED = 'DEBITED';
    case RELEASED = 'RELEASED';
    case REFUNDED = 'REFUNDED';
}
