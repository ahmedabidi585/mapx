<?php

namespace App\Services;

use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Exceptions\InvalidOrderStateException;
use App\Models\CustomQuotation;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Notifications\InformationRequested;
use App\Notifications\NewOrderNotification;
use App\Notifications\OrderStatusChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class TokenReservationService
{
    public function __construct(private readonly WalletService $walletService) {}

    /**
     * Backend-authoritative cost calculation. Never accepts a client-supplied price.
     *
     * @return array{token_cost:int,available_tokens:int,estimated_remaining:int,sufficient:bool}
     */
    public function quote(User $customer, array $data): array
    {
        $cost = $this->calculateCost($customer, $data);
        $wallet = $this->walletService->createForUser($customer);

        return [
            'token_cost' => $cost,
            'available_tokens' => $wallet->balance,
            'estimated_remaining' => $wallet->balance - $cost,
            'sufficient' => $wallet->balance >= $cost,
        ];
    }

    public function reserveForOrder(User $customer, array $data): Order
    {
        if (! $customer->isCustomer()) {
            throw new RuntimeException('Only customers may place orders.', 403);
        }

        $idempotencyKey = (string) ($data['idempotency_key'] ?? Str::uuid()->toString());
        $existing = Order::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($existing) {
            if ($existing->user_id !== $customer->id) {
                throw new RuntimeException('Idempotency key belongs to another customer.', 409);
            }

            return $existing;
        }

        $cost = $this->calculateCost($customer, $data);

        $order = DB::transaction(function () use ($customer, $data, $cost, $idempotencyKey): Order {
            $order = Order::create([
                'user_id' => $customer->id,
                'service_id' => $data['service_id'] ?? null,
                'custom_quotation_id' => $data['custom_quotation_id'] ?? null,
                'idempotency_key' => $idempotencyKey,
                'vehicle_info' => $data['vehicle_info'] ?? null,
                'ecu_type' => $data['ecu_type'] ?? null,
                'notes' => $data['notes'] ?? null,
                // file_path is set exclusively by OrderFileService after upload validation.
                'file_path' => null,
                'status' => OrderStatus::PENDING,
                'token_cost' => $cost,
                'reserved_tokens' => 0,
                'payment_status' => OrderPaymentStatus::PENDING,
            ]);

            // lockForUpdate() serializes concurrent reservations on the same wallet.
            $this->walletService->reserveAvailable(
                $customer->id,
                $cost,
                "order-reserve:{$order->id}",
                [
                    'description' => "Token reservation for order #{$order->id}",
                    'reference_type' => 'order',
                    'reference_id' => $order->id,
                ],
            );

            $order->update([
                'reserved_tokens' => $cost,
                'payment_status' => OrderPaymentStatus::RESERVED,
            ]);

            return $order->refresh();
        });

        DB::afterCommit(function () use ($order): void {
            $admins = User::query()->where('role', 'admin')->get();
            foreach ($admins as $admin) {
                $admin->notify(new NewOrderNotification($order));
            }
        });

        return $order;
    }

    public function assign(Order $order, User $technician, User $actor): Order
    {
        if (! $actor->isAdmin()) {
            throw new RuntimeException('Only administrators may assign orders.', 403);
        }

        if (! $technician->isTechnician()) {
            throw new InvalidOrderStateException('Assigned user must be a technician.');
        }

        if (! in_array($order->status, [OrderStatus::PENDING, OrderStatus::ASSIGNED], true)) {
            throw new InvalidOrderStateException('Order cannot be assigned in its current status.');
        }

        $order->update([
            'assigned_to' => $technician->id,
            'status' => OrderStatus::ASSIGNED,
        ]);

        return $order->refresh();
    }

    public function startProcessing(Order $order, User $actor): Order
    {
        if (! $this->canWorkOnOrder($order, $actor) || $order->status !== OrderStatus::ASSIGNED) {
            throw new InvalidOrderStateException('Only the assigned technician or an administrator may start processing this order.');
        }

        $previous = $order->status->value;
        $order->update(['status' => OrderStatus::PROCESSING]);
        $this->notifyCustomer($order, $previous);

        return $order->refresh();
    }

    /**
     * Permanently debit reserved tokens. Idempotent when already completed.
     */
    public function completeOrder(Order $order, ?User $actor = null, bool $suppressNotification = false): Order
    {
        if ($actor && ! $this->canWorkOnOrder($order, $actor)) {
            throw new RuntimeException('Only the assigned technician or an administrator may complete this order.', 403);
        }

        if ($order->status === OrderStatus::COMPLETED) {
            return $order;
        }

        if (! in_array($order->status, [OrderStatus::PENDING, OrderStatus::ASSIGNED, OrderStatus::PROCESSING], true)) {
            throw new InvalidOrderStateException('Order cannot be completed in its current status.');
        }

        if ($order->payment_status !== OrderPaymentStatus::RESERVED || $order->reserved_tokens <= 0) {
            throw new InvalidOrderStateException('Order has no reserved tokens to debit.');
        }

        $previous = $order->status->value;

        DB::transaction(function () use ($order, $actor): void {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->status === OrderStatus::COMPLETED) {
                return;
            }

            $this->walletService->commitReserved(
                $order->user_id,
                $lockedOrder->reserved_tokens,
                "order-complete:{$lockedOrder->id}",
                [
                    'description' => "Token debit for completed order #{$lockedOrder->id}",
                    'reference_type' => 'order',
                    'reference_id' => $lockedOrder->id,
                    'performed_by' => $actor?->id,
                ],
            );

            $lockedOrder->update([
                'status' => OrderStatus::COMPLETED,
                'payment_status' => OrderPaymentStatus::DEBITED,
                'completed_at' => now(),
            ]);
        });

        if (! $suppressNotification) {
            $this->notifyCustomer($order->refresh(), $previous);
        }

        return $order->refresh();
    }

    public function rejectOrder(Order $order, string $reason, User $actor): Order
    {
        if (! $actor->isAdmin()) {
            throw new RuntimeException('Only administrators may reject orders.', 403);
        }

        if ($order->status->isTerminal()) {
            throw new InvalidOrderStateException('Terminal orders cannot be rejected.');
        }

        if (trim($reason) === '') {
            throw new InvalidOrderStateException('A rejection reason is required.');
        }

        $previous = $order->status->value;

        DB::transaction(function () use ($order, $reason, $actor): void {
            $this->releaseIfReserved($order, $actor, OrderStatus::REJECTED);
            $order->update([
                'status' => OrderStatus::REJECTED,
                'payment_status' => OrderPaymentStatus::RELEASED,
                'rejection_reason' => $reason,
            ]);
        });

        $this->notifyCustomer($order->refresh(), $previous);

        return $order->refresh();
    }

    public function cancelOrder(Order $order, User $actor): Order
    {
        $isOwner = $order->user_id === $actor->id && $actor->isCustomer();

        if (! $actor->isAdmin() && ! $isOwner) {
            throw new RuntimeException('Only the owning customer or an administrator may cancel this order.', 403);
        }

        if ($order->status->isTerminal()) {
            throw new InvalidOrderStateException('Terminal orders cannot be cancelled.');
        }

        if ($isOwner
            && $order->status === OrderStatus::PROCESSING
            && $order->updated_at->diffInHours(now()) >= (int) config('tokens.cancellation_window_hours')) {
            throw new InvalidOrderStateException('Cancellation window has expired for an order already in processing.');
        }

        $previous = $order->status->value;

        DB::transaction(function () use ($order, $actor): void {
            $this->releaseIfReserved($order, $actor, OrderStatus::CANCELLED);
            $order->update([
                'status' => OrderStatus::CANCELLED,
                'payment_status' => OrderPaymentStatus::RELEASED,
            ]);
        });

        $this->notifyCustomer($order->refresh(), $previous);

        return $order->refresh();
    }

    public function requestInformation(Order $order, User $actor, string $message): void
    {
        if (! $this->canWorkOnOrder($order, $actor)) {
            throw new RuntimeException('Only the assigned technician or an administrator may request information.', 403);
        }

        if (trim($message) === '') {
            throw new InvalidOrderStateException('Information request message is required.');
        }

        $order->messages()->create([
            'user_id' => $actor->id,
            'message' => trim($message),
        ]);

        DB::afterCommit(fn () => $order->user->notify(new InformationRequested($order, $message, $actor)));
    }

    public function canWorkOnOrder(Order $order, User $actor): bool
    {
        return $actor->isAdmin() || ($actor->isTechnician() && $order->assigned_to === $actor->id);
    }

    public function canSeeTokenCost(Order $order, User $actor): bool
    {
        if ($actor->isAdmin() || $order->user_id === $actor->id) {
            return true;
        }

        return $actor->isTechnician()
            && $order->assigned_to === $actor->id
            && $actor->can_view_token_cost;
    }

    private function calculateCost(User $customer, array $data): int
    {
        if (! empty($data['custom_quotation_id'])) {
            $quotation = CustomQuotation::query()
                ->where('id', $data['custom_quotation_id'])
                ->where('user_id', $customer->id)
                ->where('status', 'APPROVED')
                ->firstOrFail();

            if ($quotation->token_price <= 0) {
                throw new InvalidOrderStateException('Custom quotation has no token price.');
            }

            return $quotation->token_price;
        }

        if (empty($data['service_id'])) {
            throw new InvalidOrderStateException('A service or approved custom quotation is required.');
        }

        $service = Service::query()->active()->findOrFail($data['service_id']);

        if ($service->token_price <= 0) {
            throw new InvalidOrderStateException('Selected service has no token price configured.');
        }

        return $service->token_price;
    }

    private function releaseIfReserved(Order $order, User $actor, OrderStatus $outcome): void
    {
        if ($order->payment_status !== OrderPaymentStatus::RESERVED || $order->reserved_tokens <= 0) {
            return;
        }

        $this->walletService->releaseReserved(
            $order->user_id,
            $order->reserved_tokens,
            "order-release:{$order->id}",
            [
                'description' => "Token release for {$outcome->value} order #{$order->id}",
                'reference_type' => 'order',
                'reference_id' => $order->id,
                'performed_by' => $actor->id,
            ],
        );
    }

    private function notifyCustomer(Order $order, string $previousStatus): void
    {
        DB::afterCommit(fn () => $order->user->notify(new OrderStatusChanged($order, $previousStatus)));
    }
}
