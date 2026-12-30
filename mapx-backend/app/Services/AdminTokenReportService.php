<?php

namespace App\Services;

use App\Enums\TokenPurchaseStatus;
use App\Enums\WalletTransactionType;
use App\Models\Order;
use App\Models\Service;
use App\Models\TokenPackage;
use App\Models\TokenPurchase;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminTokenReportService
{
    /** @return array<string, mixed> */
    public function stats(): array
    {
        return [
            'total_tokens_sold' => (int) TokenPurchase::query()
                ->where('status', TokenPurchaseStatus::SUCCEEDED)
                ->sum('total_tokens'),
            'total_tokens_spent' => (int) WalletTransaction::query()
                ->where('type', WalletTransactionType::DEBIT)
                ->sum('amount') * -1,
            'total_tokens_reserved' => (int) Wallet::query()->sum('reserved_balance'),
            'total_tokens_in_wallets' => (int) Wallet::query()->sum('balance') + (int) Wallet::query()->sum('reserved_balance'),
            'total_tokens_available' => (int) Wallet::query()->sum('balance'),
            'revenue' => (int) TokenPurchase::query()
                ->where('status', TokenPurchaseStatus::SUCCEEDED)
                ->sum('amount'),
            'currency' => config('tokens.currency'),
            'pending_payments_count' => TokenPurchase::query()->where('status', TokenPurchaseStatus::PENDING)->count(),
            'most_purchased_packages' => TokenPackage::query()
                ->select('token_packages.*')
                ->selectRaw('COUNT(token_purchases.id) as purchases_count')
                ->selectRaw('COALESCE(SUM(CASE WHEN token_purchases.status = ? THEN token_purchases.total_tokens ELSE 0 END), 0) as tokens_sold', [TokenPurchaseStatus::SUCCEEDED->value])
                ->leftJoin('token_purchases', 'token_purchases.token_package_id', '=', 'token_packages.id')
                ->groupBy('token_packages.id')
                ->orderByDesc('purchases_count')
                ->limit(5)
                ->get()
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'purchases_count' => (int) $p->purchases_count,
                    'tokens_sold' => (int) $p->tokens_sold,
                ]),
            'most_used_services' => Service::query()
                ->select('services.*')
                ->selectRaw('COUNT(orders.id) as orders_count')
                ->selectRaw('COALESCE(SUM(CASE WHEN orders.status = ? THEN orders.reserved_tokens ELSE 0 END), 0) as tokens_spent', ['COMPLETED'])
                ->leftJoin('orders', 'orders.service_id', '=', 'services.id')
                ->groupBy('services.id')
                ->orderByDesc('orders_count')
                ->limit(5)
                ->get()
                ->map(fn ($s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'token_price' => (int) $s->token_price,
                    'orders_count' => (int) $s->orders_count,
                    'tokens_spent' => (int) $s->tokens_spent,
                ]),
        ];
    }

    public function transactionQuery(array $filters = []): Builder
    {
        return WalletTransaction::query()
            ->with(['wallet.user:id,name,email', 'performer:id,name'])
            ->when(! empty($filters['type']), fn (Builder $q) => $q->where('type', $filters['type']))
            ->when(! empty($filters['user_id']), fn (Builder $q) => $q->whereHas('wallet', fn ($w) => $w->where('user_id', $filters['user_id'])))
            ->when(! empty($filters['wallet_id']), fn (Builder $q) => $q->where('wallet_id', $filters['wallet_id']))
            ->when(! empty($filters['date_from']), fn (Builder $q) => $q->whereDate('created_at', '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn (Builder $q) => $q->whereDate('created_at', '<=', $filters['date_to']))
            ->when(! empty($filters['search']), function (Builder $q) use ($filters): void {
                $escaped = addcslashes((string) $filters['search'], '\\%_');
                $term = '%'.$escaped.'%';
                $q->where(function (Builder $inner) use ($term): void {
                    $inner->where('idempotency_key', 'like', $term)
                        ->orWhere('description', 'like', $term)
                        ->orWhere('reference_type', 'like', $term)
                        ->orWhereHas('wallet.user', fn ($u) => $u->where('name', 'like', $term)->orWhere('email', 'like', $term));
                });
            })
            ->latest('id');
    }

    public function exportCsv(array $filters = []): StreamedResponse
    {
        $query = $this->transactionQuery($filters);

        return response()->streamDownload(function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'id', 'created_at', 'wallet_id', 'customer', 'type', 'amount',
                'balance_before', 'balance_after', 'reserved_before', 'reserved_after',
                'reference_type', 'reference_id', 'idempotency_key', 'description', 'performed_by',
            ]);

            $query->chunkById(500, function ($transactions) use ($handle): void {
                foreach ($transactions as $tx) {
                    fputcsv($handle, [
                        $tx->id,
                        $tx->created_at?->toIso8601String(),
                        $tx->wallet_id,
                        $this->csvSafe($tx->wallet?->user?->email),
                        $tx->type->value,
                        $tx->amount,
                        $tx->balance_before,
                        $tx->balance_after,
                        $tx->reserved_before,
                        $tx->reserved_after,
                        $this->csvSafe($tx->reference_type),
                        $tx->reference_id,
                        $this->csvSafe($tx->idempotency_key),
                        $this->csvSafe($tx->description),
                        $this->csvSafe($tx->performer?->name),
                    ]);
                }
            });

            fclose($handle);
        }, 'mapx-token-transactions-'.now()->format('Y-m-d-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, must-revalidate',
        ]);
    }

    /** Prevent CSV formula injection (Excel / LibreOffice). */
    private function csvSafe(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if (preg_match('/^[=+\-@\t\r]/', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }
}
