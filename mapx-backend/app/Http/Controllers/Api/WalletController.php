<?php

namespace App\Http\Controllers\Api;

use App\Enums\WalletTransactionType;
use App\Http\Controllers\Controller;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WalletController extends Controller
{
    public function __construct(private readonly WalletService $walletService) {}

    public function index(Request $request): JsonResponse
    {
        $wallet = $this->walletService->createForUser($request->user());

        return response()->json([
            'data' => [
                ...$wallet->toArray(),
                'total_tokens' => $wallet->total_tokens,
                'currency' => config('tokens.currency'),
                'expiration_enabled' => (bool) config('tokens.expiration_enabled'),
            ],
        ]);
    }

    public function transactions(Request $request): JsonResponse
    {
        $wallet = $this->walletService->createForUser($request->user());
        $filters = $request->validate([
            'type' => ['nullable', Rule::in(WalletTransactionType::values())],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = WalletTransaction::query()
            ->where('wallet_id', $wallet->id)
            ->when(! empty($filters['type']), fn ($q) => $q->where('type', $filters['type']))
            ->when(! empty($filters['date_from']), fn ($q) => $q->whereDate('created_at', '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn ($q) => $q->whereDate('created_at', '<=', $filters['date_to']))
            ->latest('id');

        return response()->json($query->paginate($filters['per_page'] ?? 20));
    }
}
