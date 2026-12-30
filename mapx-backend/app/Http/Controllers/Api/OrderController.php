<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Exceptions\InvalidOrderStateException;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\User;
use App\Notifications\OrderFileReady;
use App\Notifications\OrderStatusChanged;
use App\Services\OrderFileService;
use App\Services\TokenReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    public function __construct(
        private readonly TokenReservationService $reservations,
        private readonly OrderFileService $files,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Order::query()
            ->with(['user:id,name,email', 'service:id,name,token_price', 'technician:id,name', 'customQuotation'])
            ->when($user->isCustomer(), fn ($q) => $q->where('user_id', $user->id))
            ->when($user->isTechnician(), fn ($q) => $q->where('assigned_to', $user->id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('search'), function ($q) use ($request): void {
                $escaped = addcslashes((string) $request->string('search'), '\\%_');
                $term = '%'.$escaped.'%';
                $q->where(function ($sub) use ($term): void {
                    $sub->where('vehicle_info', 'like', $term)
                        ->orWhere('ecu_type', 'like', $term)
                        ->orWhere('original_filename', 'like', $term)
                        ->orWhere('result_filename', 'like', $term)
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('email', 'like', $term));
                });
            })
            ->latest('id');

        $orders = $query->paginate($request->integer('per_page', 20))
            ->through(fn (Order $order) => $this->serialize($order, $user));

        return response()->json($orders);
    }

    public function quote(Request $request): JsonResponse
    {
        Gate::authorize('create', Order::class);

        $data = $request->validate([
            'service_id' => ['nullable', 'integer', 'exists:services,id'],
            'custom_quotation_id' => ['nullable', 'integer', 'exists:custom_quotations,id'],
        ]);

        return response()->json(['data' => $this->reservations->quote($request->user(), $data)]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Order::class);

        $data = $request->validate([
            'service_id' => ['nullable', 'integer', 'exists:services,id'],
            'custom_quotation_id' => ['nullable', 'integer', 'exists:custom_quotations,id'],
            'vehicle_info' => ['nullable', 'string', 'max:255'],
            'ecu_type' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'idempotency_key' => ['nullable', 'string', 'max:128'],
            'original_file' => ['nullable', 'file', 'max:'.$this->files->maxSizeKb()],
        ]);

        $uploadedFile = $request->file('original_file');
        if ($uploadedFile) {
            $this->files->validateFile($uploadedFile, 'original_file');
        }

        $order = DB::transaction(function () use ($request, $data, $uploadedFile): Order {
            $order = $this->reservations->reserveForOrder($request->user(), $data);

            // Attach original file only if one has not already been uploaded (idempotent retry protection).
            if ($uploadedFile && ! $order->hasOriginalFile()) {
                $order = $this->files->storeOriginalFile($order, $uploadedFile, $request->user(), $request);
            }

            return $order;
        });

        return response()->json([
            'data' => $this->serialize(
                $order->load(['user:id,name,email', 'service', 'customQuotation', 'technician:id,name']),
                $request->user(),
            ),
        ], 201);
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('view', $order);

        $viewer = $request->user();
        $order->load([
            'user:id,name,email,created_at',
            'service',
            'customQuotation',
            'technician:id,name,email',
            'deliveredBy:id,name',
            'messages.user:id,name,role',
        ]);

        $payload = $this->serialize($order, $viewer, includeRelations: true);

        if ($viewer->isAdmin()) {
            $payload['audit_logs'] = AuditLog::query()
                ->with('actor:id,name,role')
                ->where('subject_type', 'order')
                ->where('subject_id', $order->id)
                ->latest('id')
                ->limit(50)
                ->get();
        }

        return response()->json(['data' => $payload]);
    }

    public function assign(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('assign', Order::class);

        $data = $request->validate([
            'technician_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $technician = User::query()->whereKey($data['technician_id'])->where('role', 'technician')->firstOrFail();
        $order = $this->reservations->assign($order, $technician, $request->user());

        AuditLog::create([
            'actor_id' => $request->user()->id,
            'action' => 'order.assigned',
            'subject_type' => 'order',
            'subject_id' => $order->id,
            'reason' => "Assigned order #{$order->id} to technician {$technician->name}",
            'metadata' => ['technician_id' => $technician->id],
        ]);

        return response()->json([
            'data' => $this->serialize($order->load(['user:id,name,email', 'service', 'customQuotation', 'technician:id,name']), $request->user()),
        ]);
    }

    public function startProcessing(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('view', $order);
        $order = $this->reservations->startProcessing($order, $request->user());

        return response()->json(['data' => $this->serialize($order, $request->user())]);
    }

    public function updateStatus(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('work', $order);

        $data = $request->validate([
            'status' => ['required', Rule::in([
                OrderStatus::PENDING->value,
                OrderStatus::ASSIGNED->value,
                OrderStatus::PROCESSING->value,
            ])],
        ]);

        if ($order->status->isTerminal()) {
            throw new InvalidOrderStateException('Cannot modify the status of a terminal order.');
        }

        $previous = $order->status->value;
        $target = OrderStatus::from($data['status']);

        if ($previous !== $target->value) {
            $order->update(['status' => $target]);

            AuditLog::create([
                'actor_id' => $request->user()->id,
                'action' => 'order.status_updated',
                'subject_type' => 'order',
                'subject_id' => $order->id,
                'reason' => "Changed order status from {$previous} to {$target->value}",
                'metadata' => ['from' => $previous, 'to' => $target->value],
            ]);

            DB::afterCommit(fn () => $order->user->notify(new OrderStatusChanged($order->refresh(), $previous)));
        }

        return response()->json([
            'data' => $this->serialize($order->refresh()->load(['user:id,name,email', 'service', 'customQuotation', 'technician:id,name']), $request->user()),
        ]);
    }

    public function updateNotes(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('work', $order);

        $data = $request->validate([
            'technical_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $order->update(['technical_notes' => $data['technical_notes'] ?? null]);

        AuditLog::create([
            'actor_id' => $request->user()->id,
            'action' => 'order.technical_notes_updated',
            'subject_type' => 'order',
            'subject_id' => $order->id,
            'reason' => "Updated technical notes on order #{$order->id}",
        ]);

        return response()->json([
            'data' => $this->serialize($order->refresh(), $request->user()),
        ]);
    }

    public function uploadOriginal(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('uploadOriginal', $order);

        $request->validate([
            'original_file' => ['required', 'file', 'max:'.$this->files->maxSizeKb()],
        ]);

        $order = $this->files->storeOriginalFile($order, $request->file('original_file'), $request->user(), $request);

        return response()->json([
            'data' => $this->serialize($order, $request->user()),
        ]);
    }

    public function uploadResult(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('uploadResult', $order);

        $request->validate([
            'result_file' => ['required', 'file', 'max:'.$this->files->maxSizeKb()],
        ]);

        $order = $this->files->storeResultFile($order, $request->file('result_file'), $request->user(), $request);

        return response()->json([
            'data' => $this->serialize($order, $request->user()),
        ]);
    }

    /**
     * Confirm delivery of the processed ECU file:
     * 1. Verify processed result file exists (uploading inline if provided).
     * 2. Store privately in MinIO/order_files storage.
     * 3. Finalize token deduction.
     * 4. Set order status to COMPLETED.
     * 5. Record delivery metadata & customer-visible completion notes.
     * 6. Notify customer via database + email (OrderFileReady).
     */
    public function deliver(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('deliver', $order);

        $data = $request->validate([
            'completion_notes' => ['nullable', 'string', 'max:5000'],
            'result_file' => ['nullable', 'file', 'max:'.$this->files->maxSizeKb()],
        ]);

        if ($order->status === OrderStatus::COMPLETED) {
            return response()->json([
                'data' => $this->serialize($order->load(['user:id,name,email', 'service', 'customQuotation', 'technician:id,name', 'deliveredBy:id,name']), $request->user()),
                'message' => 'Order was already delivered.',
            ]);
        }

        if ($order->status->isTerminal()) {
            throw new InvalidOrderStateException('Cannot deliver a rejected or cancelled order.');
        }

        if ($request->hasFile('result_file')) {
            $order = $this->files->storeResultFile($order, $request->file('result_file'), $request->user(), $request);
        }

        if (! $this->files->resultFileExistsOnDisk($order)) {
            return response()->json([
                'message' => 'Please upload a processed result ECU file before confirming delivery.',
            ], 422);
        }

        $actor = $request->user();
        $completionNotes = isset($data['completion_notes']) ? trim($data['completion_notes']) : $order->completion_notes;

        $order = DB::transaction(function () use ($order, $actor, $completionNotes): Order {
            $order = $this->reservations->completeOrder($order, $actor, suppressNotification: true);

            $order->update([
                'completion_notes' => $completionNotes ?: null,
                'delivered_at' => now(),
                'delivered_by' => $actor->id,
            ]);

            AuditLog::create([
                'actor_id' => $actor->id,
                'action' => 'order.delivered',
                'subject_type' => 'order',
                'subject_id' => $order->id,
                'reason' => "Delivered processed ECU file {$order->result_filename} and finalized token deduction",
                'metadata' => [
                    'result_filename' => $order->result_filename,
                    'result_file_size' => $order->result_file_size,
                    'result_file_sha256' => $order->result_file_sha256,
                    'tokens_debited' => $order->token_cost,
                ],
            ]);

            return $order->refresh();
        });

        DB::afterCommit(fn () => $order->user->notify(new OrderFileReady($order)));

        return response()->json([
            'message' => 'Processed file delivered, tokens finalized, and customer notified.',
            'data' => $this->serialize(
                $order->load(['user:id,name,email', 'service', 'customQuotation', 'technician:id,name', 'deliveredBy:id,name']),
                $actor,
            ),
        ]);
    }

    public function downloadFile(Request $request, Order $order, string $type): StreamedResponse
    {
        if ($type === 'original') {
            Gate::authorize('downloadOriginal', $order);
        } elseif ($type === 'result') {
            Gate::authorize('downloadResult', $order);
        } else {
            abort(404, 'Unknown file type.');
        }

        return $this->files->streamDownload($order, $type, $request->user(), $request);
    }

    public function signedDownloadUrl(Request $request, Order $order, string $type): JsonResponse
    {
        if ($type === 'original') {
            Gate::authorize('downloadOriginal', $order);
        } elseif ($type === 'result') {
            Gate::authorize('downloadResult', $order);
        } else {
            abort(404, 'Unknown file type.');
        }

        $url = $this->files->createSignedDownloadUrl($order, $type, $request->user());

        return response()->json([
            'url' => $url,
            'expires_in_minutes' => $this->files->signedUrlTtlMinutes(),
        ]);
    }

    public function signedDownload(Request $request, Order $order, string $type): StreamedResponse
    {
        $userId = (int) $request->query('uid');
        $user = User::query()->find($userId);

        if (! $user) {
            abort(403, 'Unauthorized download link.');
        }

        $ability = $type === 'original' ? 'downloadOriginal' : ($type === 'result' ? 'downloadResult' : null);
        if (! $ability || ! Gate::forUser($user)->allows($ability, $order)) {
            abort(403, 'You are not authorized to access this file.');
        }

        return $this->files->streamDownload($order, $type, $user, $request);
    }

    public function complete(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('work', $order);
        $order = $this->reservations->completeOrder($order, $request->user());

        return response()->json(['data' => $this->serialize($order, $request->user())]);
    }

    public function reject(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('reject', Order::class);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3']]);
        $order = $this->reservations->rejectOrder($order, $data['reason'], $request->user());

        return response()->json(['data' => $this->serialize($order, $request->user())]);
    }

    public function cancel(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('cancel', $order);
        $order = $this->reservations->cancelOrder($order, $request->user());

        return response()->json(['data' => $this->serialize($order, $request->user())]);
    }

    public function requestInformation(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('work', $order);
        $data = $request->validate(['message' => ['required', 'string', 'min:3']]);
        $this->reservations->requestInformation($order, $request->user(), $data['message']);

        return response()->json(['message' => 'Information request sent.']);
    }

    private function serialize(Order $order, User $viewer, bool $includeRelations = false): array
    {
        $data = $order->toArray();
        $canSeeCost = Gate::forUser($viewer)->allows('seeTokenCost', $order);
        $canWork = Gate::forUser($viewer)->allows('work', $order);

        if (! $canSeeCost) {
            unset($data['token_cost'], $data['reserved_tokens']);
        }

        if (! $canWork) {
            unset($data['technical_notes']);
        }

        $data['can_see_token_cost'] = $canSeeCost;
        $data['can_work'] = $canWork;
        $data['has_original_file'] = $order->hasOriginalFile();
        $data['has_result_file'] = $order->hasResultFile();

        if (! $includeRelations) {
            unset($data['messages']);
        }

        return $data;
    }
}
