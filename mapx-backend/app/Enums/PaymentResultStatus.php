<?php

namespace App\Enums;

enum PaymentResultStatus: string
{
    case SUCCESSFUL = 'SUCCESSFUL';
    case FAILED = 'FAILED';
    case PENDING = 'PENDING';
}
