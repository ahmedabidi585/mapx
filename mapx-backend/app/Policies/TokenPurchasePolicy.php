<?php

namespace App\Policies;

use App\Models\TokenPurchase;
use App\Models\User;

class TokenPurchasePolicy
{
    public function create(User $user): bool
    {
        // Technicians and administrators cannot purchase on behalf of customers.
        return $user->isCustomer();
    }

    public function view(User $user, TokenPurchase $purchase): bool
    {
        return $user->isAdmin() || $purchase->user_id === $user->id;
    }

    public function downloadInvoice(User $user, TokenPurchase $purchase): bool
    {
        return $user->isAdmin() || $purchase->user_id === $user->id;
    }
}
