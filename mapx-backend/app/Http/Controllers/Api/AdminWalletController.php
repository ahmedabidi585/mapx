<?php

namespace App\Http\Controllers\Api;

use App\Enums\TokenPurchaseStatus;
use App\Enums\WalletTransactionType;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CustomQuotation;
use App\Models\Service;
use App\Models\TokenPackage;
use App\Models\TokenPurchase;
use App\Models\User;
use App\Models\Wallet;
use App\Services\AdminTokenReportService;
use App\Services\TokenPackageService;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminWalletController extends Controller
{
    public function __construct(
        private readonly WalletService $walletService,
        private readonly TokenPackageService $packages,
        private readonly AdminTokenReportService $reports,
    ) {}

    public function dashboard(): JsonResponse
    {
        return response()->json([
            'stats' => $this->reports->stats(),
            'pending_payments' => TokenPurchase::query()
                ->with(['user:id,name,email', 'package:id,name'])
                ->where('status', TokenPurchaseStatus::PENDING)
                ->latest('id')
                ->limit(10)
                ->get(),
            'recent_transactions' => $this->reports->transactionQuery()->limit(15)->get(),
            'recent_audit_logs' => AuditLog::query()->with('actor:id,name')->latest('id')->limit(10)->get(),
        ]);
    }

    public function wallets(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Wallet::query()
            ->with('user:id,name,email,role,created_at')
            ->when(! empty($filters['search']), fn ($q) => $q->whereHas('user', function ($u) use ($filters): void {
                $escaped = addcslashes((string) $filters['search'], '\\%_');
                $u->where('name', 'like', '%'.$escaped.'%')
                    ->orWhere('email', 'like', '%'.$escaped.'%');
            }))
            ->latest('id');

        return response()->json($query->paginate($filters['per_page'] ?? 25));
    }

    public function wallet(Wallet $wallet): JsonResponse
    {
        return response()->json([
            'data' => $wallet->load('user:id,name,email,role'),
            'transactions' => $wallet->transactions()->with('performer:id,name')->paginate(25),
        ]);
    }

    public function adjust(Request $request, Wallet $wallet): JsonResponse
    {
        Gate::authorize('adjust', $wallet);

        $data = $request->validate([
            'type' => ['required', Rule::in([
                WalletTransactionType::ADMIN_CREDIT->value,
                WalletTransactionType::ADMIN_DEBIT->value,
                WalletTransactionType::BONUS->value,
                WalletTransactionType::REFUND->value,
            ])],
            'amount' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'approved' => ['nullable', 'boolean'],
            'reference_type' => ['nullable', 'string', 'max:64'],
            'reference_id' => ['nullable', 'integer'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ]);

        $transaction = $this->walletService->adjust(
            $request->user(),
            $wallet,
            WalletTransactionType::from($data['type']),
            (int) $data['amount'],
            $data['reason'],
            $data['idempotency_key'] ?? 'admin-adjust:'.Str::uuid()->toString(),
            [
                'reference_type' => $data['reference_type'] ?? null,
                'reference_id' => $data['reference_id'] ?? null,
                'approved' => (bool) ($data['approved'] ?? false),
            ],
        );

        return response()->json([
            'data' => $transaction,
            'wallet' => $wallet->refresh(),
        ], 201);
    }

    public function tokenPackages(Request $request): JsonResponse
    {
        return response()->json($this->packages->paginate($request->integer('per_page', 25)));
    }

    public function storeTokenPackage(Request $request): JsonResponse
    {
        Gate::authorize('manage', TokenPackage::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price' => ['required', 'integer', 'min:0'],
            'token_amount' => ['required', 'integer', 'min:1'],
            'bonus_tokens' => ['required_without:token_amount', 'integer', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        return response()->json(['data' => $this->packages->create($data, $request->user())], 201);
    }

    public function updateTokenPackage(Request $request, TokenPackage $package): JsonResponse
    {
        Gate::authorize('manage', TokenPackage::class);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price' => ['sometimes', 'integer', 'min:0'],
            'token_amount' => ['sometimes', 'integer', 'min:1'],
            'bonus_tokens' => ['sometimes', 'integer', 'min:0'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return response()->json(['data' => $this->packages->update($package, $data, $request->user())]);
    }

    public function deleteTokenPackage(Request $request, TokenPackage $package): JsonResponse
    {
        Gate::authorize('manage', TokenPackage::class);

        $this->packages->disable($package, $request->user());

        return response()->json(['message' => 'Package disabled.', 'data' => $package->refresh()]);
    }

    public function transactions(Request $request): JsonResponse|StreamedResponse
    {
        Gate::authorize('viewAny', \App\Models\WalletTransaction::class);

        $filters = $request->validate([
            'type' => ['nullable', Rule::in(WalletTransactionType::values())],
            'wallet_id' => ['nullable', 'integer'],
            'user_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'search' => ['nullable', 'string', 'max:120'],
            'format' => ['nullable', 'in:json,csv'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        if (($filters['format'] ?? 'json') === 'csv') {
            Gate::authorize('export', \App\Models\WalletTransaction::class);

            AuditLog::create([
                'actor_id' => $request->user()->id,
                'action' => 'transactions.export_csv',
                'reason' => 'Exported token transaction history to CSV',
                'metadata' => $filters,
            ]);

            return $this->reports->exportCsv($filters);
        }

        return response()->json($this->reports->transactionQuery($filters)->paginate($filters['per_page'] ?? 25));
    }

    public function pendingPayments(): JsonResponse
    {
        return response()->json([
            'data' => TokenPurchase::query()
                ->with(['user:id,name,email', 'package:id,name'])
                ->where('status', TokenPurchaseStatus::PENDING)
                ->latest('id')
                ->paginate(25),
        ]);
    }

    public function services(): JsonResponse
    {
        return response()->json(['data' => Service::query()->orderBy('token_price')->get()]);
    }

    public function storeService(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:120', 'unique:services,slug'],
            'description' => ['nullable', 'string'],
            'category' => ['nullable', 'string', 'max:80'],
            'token_price' => ['required', 'integer', 'min:1'],
            'is_active' => ['nullable', 'boolean'],
            'is_custom' => ['nullable', 'boolean'],
        ]);

        return response()->json(['data' => Service::create($data)], 201);
    }

    public function updateService(Request $request, Service $service): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'category' => ['sometimes', 'string', 'max:80'],
            'token_price' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $service->update($data);

        AuditLog::create([
            'actor_id' => $request->user()->id,
            'action' => 'service.update',
            'subject_type' => 'service',
            'subject_id' => $service->id,
            'reason' => 'Updated service token price or activation status',
            'metadata' => $data,
        ]);

        return response()->json(['data' => $service->refresh()]);
    }

    public function quotations(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'service_name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'token_price' => ['required', 'integer', 'min:1'],
        ]);

        $customer = User::query()->whereKey($data['user_id'])->where('role', 'customer')->firstOrFail();

        $quotation = CustomQuotation::create([
            'user_id' => $customer->id,
            'created_by' => $request->user()->id,
            'service_name' => $data['service_name'],
            'description' => $data['description'] ?? null,
            'token_price' => (int) $data['token_price'],
            'status' => 'APPROVED',
        ]);

        AuditLog::create([
            'actor_id' => $request->user()->id,
            'action' => 'quotation.create',
            'subject_type' => 'custom_quotation',
            'subject_id' => $quotation->id,
            'reason' => "Created custom quotation of {$quotation->token_price} tokens for {$customer->email}",
        ]);

        return response()->json(['data' => $quotation], 201);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        return response()->json(
            AuditLog::query()->with('actor:id,name,email')->latest('id')->paginate($request->integer('per_page', 25))
        );
    }

    public function technicians(): JsonResponse
    {
        return response()->json([
            'data' => User::query()
                ->where('role', 'technician')
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'can_view_token_cost']),
        ]);
    }
}
