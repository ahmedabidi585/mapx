<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TokenPurchase;
use App\Services\Invoices\InvoiceService;
use App\Services\TokenPurchaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TokenPurchaseController extends Controller
{
    public function __construct(
        private readonly TokenPurchaseService $purchases,
        private readonly InvoiceService $invoices,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = TokenPurchase::query()
            ->with(['package:id,name,description', 'invoice:id,token_purchase_id,invoice_number,amount,currency,tokens,issued_at'])
            ->where('user_id', $request->user()->id)
            ->latest('id');

        return response()->json($query->paginate($request->integer('per_page', 20)));
    }

    public function show(Request $request, TokenPurchase $purchase): JsonResponse
    {
        Gate::authorize('view', $purchase);

        return response()->json([
            'data' => $purchase->load(['package', 'invoice']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', TokenPurchase::class);

        $data = $request->validate([
            'token_package_id' => ['required', 'integer', 'exists:token_packages,id'],
            'idempotency_key' => ['required', 'string', 'max:128'],
        ]);

        $purchase = $this->purchases->initiate(
            $request->user(),
            (int) $data['token_package_id'],
            $data['idempotency_key'],
        );

        return response()->json([
            'data' => $purchase->load('package'),
            'checkout_url' => $purchase->checkout_url,
        ], 201);
    }

    public function invoice(Request $request, TokenPurchase $purchase): StreamedResponse|BinaryFileResponse|JsonResponse
    {
        Gate::authorize('downloadInvoice', $purchase);

        if (! $purchase->invoice) {
            return response()->json(['message' => 'Invoice is available after confirmed payment.'], 404);
        }

        $contents = $this->invoices->downloadContents($purchase->invoice);

        $safeFilename = preg_replace('/[^\w.\-]/', '_', $purchase->invoice->invoice_number).'.pdf';

        return response()->streamDownload(
            fn () => print $contents,
            $safeFilename,
            [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store, must-revalidate',
            ],
        );
    }

    /** Server-side provider callback. No Sanctum session; signature verified. */
    public function webhook(Request $request): JsonResponse
    {
        $raw = $request->getContent();
        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            return response()->json(['message' => 'Invalid JSON payload.'], 400);
        }

        $purchase = $this->purchases->handleWebhook(
            ['raw' => $raw, 'data' => $decoded],
            $request->headers->all(),
        );

        return response()->json([
            'message' => 'Webhook processed.',
            'data' => [
                'payment_reference' => $purchase->payment_reference,
                'status' => $purchase->status->value,
                'total_tokens' => $purchase->total_tokens,
            ],
        ]);
    }

    /** Development-only: invokes the signed mock callback path. */
    public function mockComplete(Request $request, TokenPurchase $purchase): JsonResponse
    {
        $data = $request->validate([
            'success' => ['required', 'boolean'],
        ]);

        $purchase = $this->purchases->confirmMockPayment($purchase, $request->user(), (bool) $data['success']);

        return response()->json(['data' => $purchase->load('package', 'invoice')]);
    }
}
