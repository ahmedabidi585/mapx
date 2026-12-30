<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\WalletTransactionType;
use App\Exceptions\InsufficientTokenBalanceException;
use App\Exceptions\RefundNotAllowedException;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * All wallet mutations live here. Every mutation:
 *  - runs inside a PostgreSQL transaction,
 *  - locks the wallet row with lockForUpdate(),
 *  - is idempotent via a unique (wallet_id, idempotency_key) ledger entry,
 *  - appends an immutable ledger record with before/after balances,
 *  - enforces non-negative balances.
 */
class WalletService
{
    public function createForUser(User $user): Wallet
    {
        return DB::transaction(function () use ($user): Wallet {
            $wallet = Wallet::query()->where('user_id', $user->id)->lockForUpdate()->first();

            if (! $wallet) {
                $wallet = Wallet::create([
                    'user_id' => $user->id,
                    'balance' => 0,
                    'reserved_balance' => 0,
                    'total_purchased' => 0,
                    'total_spent' => 0,
                ]);
            }

            if (config('tokens.registration_bonus_enabled') && (int) config('tokens.registration_bonus_tokens') > 0) {
                $bonus = (int) config('tokens.registration_bonus_tokens');

                $this->applyMutation(
                    $wallet,
                    WalletTransactionType::BONUS,
                    $bonus,
                    0,
                    0,
                    0,
                    "registration-bonus:{$user->id}",
                    ['description' => 'Registration bonus tokens'],
                );
            }

            return $wallet->refresh();
        });
    }

    public function lockWallet(Wallet|int $wallet): Wallet
    {
        $id = $wallet instanceof Wallet ? $wallet->getKey() : $wallet;

        return Wallet::query()->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    public function creditAvailable(
        Wallet|int $wallet,
        int $amount,
        WalletTransactionType $type,
        string $idempotencyKey,
        array $context = [],
    ): WalletTransaction {
        $this->assertCreditType($type);

        return DB::transaction(fn () => $this->applyMutation(
            $this->lockWallet($wallet),
            $type,
            $amount,
            0,
            $type === WalletTransactionType::PURCHASE ? $amount : 0,
            0,
            $idempotencyKey,
            $context,
        ));
    }

    public function debitAvailable(
        Wallet|int $wallet,
        int $amount,
        WalletTransactionType $type,
        string $idempotencyKey,
        array $context = [],
    ): WalletTransaction {
        $this->assertDebitType($type);

        return DB::transaction(fn () => $this->applyMutation(
            $this->lockWallet($wallet),
            $type,
            -$amount,
            0,
            0,
            0,
            $idempotencyKey,
            $context,
        ));
    }

    public function reserveAvailable(
        Wallet|int $wallet,
        int $amount,
        string $idempotencyKey,
        array $context = [],
    ): WalletTransaction {
        return DB::transaction(fn () => $this->applyMutation(
            $this->lockWallet($wallet),
            WalletTransactionType::RESERVATION,
            -$amount,
            $amount,
            0,
            0,
            $idempotencyKey,
            $context,
        ));
    }

    public function releaseReserved(
        Wallet|int $wallet,
        int $amount,
        string $idempotencyKey,
        array $context = [],
    ): WalletTransaction {
        return DB::transaction(fn () => $this->applyMutation(
            $this->lockWallet($wallet),
            WalletTransactionType::RELEASE,
            $amount,
            -$amount,
            0,
            0,
            $idempotencyKey,
            $context,
        ));
    }

    /**
     * Permanently consume reserved tokens when an order completes.
     * Available balance is unchanged (tokens were moved out at reservation),
     * while reserved_balance decreases and total_spent increases.
     */
    public function commitReserved(
        Wallet|int $wallet,
        int $amount,
        string $idempotencyKey,
        array $context = [],
    ): WalletTransaction {
        return DB::transaction(fn () => $this->applyMutation(
            $this->lockWallet($wallet),
            WalletTransactionType::DEBIT,
            0,
            -$amount,
            0,
            $amount,
            $idempotencyKey,
            $context,
        ));
    }

    /**
     * Administrator-only manual adjustment. Requires a written reason and
     * always produces an audit log entry. Direct balance edits are forbidden.
     */
    public function adjust(
        User $actor,
        Wallet $wallet,
        WalletTransactionType $type,
        int $amount,
        string $reason,
        string $idempotencyKey,
        array $context = [],
    ): WalletTransaction {
        if (! $actor->isAdmin()) {
            throw new RuntimeException('Only administrators may adjust wallet balances.', 403);
        }

        if (mb_strlen(trim($reason)) < 5) {
            throw new InvalidArgumentException('A reason of at least 5 characters is required for balance adjustments.');
        }

        $allowed = [
            WalletTransactionType::ADMIN_CREDIT,
            WalletTransactionType::ADMIN_DEBIT,
            WalletTransactionType::BONUS,
            WalletTransactionType::REFUND,
        ];

        if (! in_array($type, $allowed, true)) {
            throw new InvalidArgumentException('Unsupported adjustment transaction type.');
        }

        if ($type === WalletTransactionType::REFUND) {
            $referenceType = $context['reference_type'] ?? null;
            $referenceId = $context['reference_id'] ?? null;

            if ($referenceType === 'order' && $referenceId) {
                $order = Order::find($referenceId);

                if ($order && $order->status->value === 'COMPLETED' && ! ($context['approved'] ?? false)) {
                    throw new RefundNotAllowedException(
                        'Completed orders cannot be refunded automatically. Explicit administrator approval is required.',
                    );
                }
            }
        }

        return DB::transaction(function () use ($actor, $wallet, $type, $amount, $reason, $idempotencyKey, $context): WalletTransaction {
            $locked = $this->lockWallet($wallet);
            $isCredit = in_array($type, [WalletTransactionType::ADMIN_CREDIT, WalletTransactionType::BONUS, WalletTransactionType::REFUND], true);

            $existing = WalletTransaction::query()
                ->where('wallet_id', $locked->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            $transaction = $this->applyMutation(
                $locked,
                $type,
                $isCredit ? $amount : -$amount,
                0,
                0,
                0,
                $idempotencyKey,
                [
                    ...$context,
                    'description' => $reason,
                    'performed_by' => $actor->id,
                ],
            );

            if (! $existing) {
                AuditLog::create([
                    'actor_id' => $actor->id,
                    'action' => 'wallet.adjust',
                    'subject_type' => 'wallet',
                    'subject_id' => $locked->id,
                    'reason' => $reason,
                    'metadata' => [
                        'type' => $type->value,
                        'amount' => $amount,
                        'idempotency_key' => $idempotencyKey,
                        'balance_before' => $transaction->balance_before,
                        'balance_after' => $transaction->balance_after,
                        'reserved_before' => $transaction->reserved_before,
                        'reserved_after' => $transaction->reserved_after,
                        'transaction_id' => $transaction->id,
                        'approved' => (bool) ($context['approved'] ?? false),
                    ],
                ]);
            }

            return $transaction;
        });
    }

    /**
     * Called on an already transaction-locked wallet row.
     */
    private function applyMutation(
        Wallet $wallet,
        WalletTransactionType $type,
        int $balanceDelta,
        int $reservedDelta,
        int $purchasedDelta,
        int $spentDelta,
        string $idempotencyKey,
        array $context,
    ): WalletTransaction {
        if ($idempotencyKey === '') {
            throw new InvalidArgumentException('An idempotency key is required for wallet operations.');
        }

        $existing = WalletTransaction::query()
            ->where('wallet_id', $wallet->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing) {
            return $existing;
        }

        $balanceBefore = $wallet->balance;
        $reservedBefore = $wallet->reserved_balance;
        $balanceAfter = $balanceBefore + $balanceDelta;
        $reservedAfter = $reservedBefore + $reservedDelta;

        // DEBIT consumes reserved tokens, so its ledger amount is -amount even
        // though available balance does not change at completion time.
        $ledgerAmount = $type === WalletTransactionType::DEBIT
            ? -abs($reservedDelta)
            : $balanceDelta;

        if ($ledgerAmount === 0 && $type !== WalletTransactionType::DEBIT) {
            throw new InvalidArgumentException('Transaction amount must be a non-zero integer.');
        }

        if ($balanceAfter < 0) {
            throw new InsufficientTokenBalanceException(
                required: abs($balanceDelta),
                available: $balanceBefore,
                message: 'Insufficient available token balance.',
            );
        }

        if ($reservedAfter < 0) {
            throw new RuntimeException('Insufficient reserved token balance.', 409);
        }

        $wallet->update([
            'balance' => $balanceAfter,
            'reserved_balance' => $reservedAfter,
            'total_purchased' => $wallet->total_purchased + $purchasedDelta,
            'total_spent' => $wallet->total_spent + $spentDelta,
        ]);

        $performer = $context['performed_by'] ?? null;

        return WalletTransaction::create([
            'wallet_id' => $wallet->id,
            'type' => $type,
            'amount' => $ledgerAmount,
            'balance_before' => $balanceBefore,
            'balance_after' => $balanceAfter,
            'reserved_before' => $reservedBefore,
            'reserved_after' => $reservedAfter,
            'reference_type' => $context['reference_type'] ?? null,
            'reference_id' => $context['reference_id'] ?? null,
            'idempotency_key' => $idempotencyKey,
            'description' => $context['description'] ?? null,
            'performed_by' => $performer instanceof User ? $performer->id : $performer,
            'created_at' => $context['created_at'] ?? now(),
        ]);
    }

    private function assertCreditType(WalletTransactionType $type): void
    {
        if (! in_array($type, [
            WalletTransactionType::PURCHASE,
            WalletTransactionType::BONUS,
            WalletTransactionType::ADMIN_CREDIT,
            WalletTransactionType::REFUND,
            WalletTransactionType::RELEASE,
        ], true)) {
            throw new InvalidArgumentException("{$type->value} is not a credit transaction type.");
        }
    }

    private function assertDebitType(WalletTransactionType $type): void
    {
        if (! in_array($type, [WalletTransactionType::ADMIN_DEBIT], true)) {
            throw new InvalidArgumentException("{$type->value} is not a direct debit transaction type.");
        }
    }

    public function isAdministrator(User $user): bool
    {
        return $user->role === UserRole::ADMIN;
    }
}
