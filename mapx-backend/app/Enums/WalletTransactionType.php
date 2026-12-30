<?php

namespace App\Enums;

enum WalletTransactionType: string
{
    case PURCHASE = 'PURCHASE';
    case RESERVATION = 'RESERVATION';
    case DEBIT = 'DEBIT';
    case RELEASE = 'RELEASE';
    case REFUND = 'REFUND';
    case ADMIN_CREDIT = 'ADMIN_CREDIT';
    case ADMIN_DEBIT = 'ADMIN_DEBIT';
    case BONUS = 'BONUS';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
