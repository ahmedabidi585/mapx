<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        return $user->isAdmin()
            || $order->user_id === $user->id
            || ($user->isTechnician() && $order->assigned_to === $user->id);
    }

    public function create(User $user): bool
    {
        return $user->isCustomer();
    }

    public function seeTokenCost(User $user, Order $order): bool
    {
        if ($user->isAdmin() || $order->user_id === $user->id) {
            return true;
        }

        return $user->isTechnician()
            && $order->assigned_to === $user->id
            && $user->can_view_token_cost;
    }

    public function work(User $user, Order $order): bool
    {
        return $user->isAdmin() || ($user->isTechnician() && $order->assigned_to === $user->id);
    }

    public function assign(User $user): bool
    {
        return $user->isAdmin();
    }

    public function reject(User $user): bool
    {
        return $user->isAdmin();
    }

    public function cancel(User $user, Order $order): bool
    {
        return $user->isAdmin() || ($user->isCustomer() && $order->user_id === $user->id);
    }

    public function uploadOriginal(User $user, Order $order): bool
    {
        return $user->isAdmin() || ($user->isCustomer() && $order->user_id === $user->id);
    }

    public function uploadResult(User $user, Order $order): bool
    {
        return $this->work($user, $order);
    }

    public function deliver(User $user, Order $order): bool
    {
        return $this->work($user, $order);
    }

    public function downloadOriginal(User $user, Order $order): bool
    {
        return $this->view($user, $order);
    }

    public function downloadResult(User $user, Order $order): bool
    {
        return $this->view($user, $order);
    }

    public function message(User $user, Order $order): bool
    {
        return $this->view($user, $order);
    }
}
