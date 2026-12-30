<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WalletTransaction;

class WalletTransactionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, WalletTransaction $transaction): bool
    {
        return $user->isAdmin() || $transaction->wallet?->user_id === $user->id;
    }

    public function export(User $user): bool
    {
        return $user->isAdmin();
    }

    public function adjust(User $user): bool
    {
        return $user->isAdmin();
    }
}
