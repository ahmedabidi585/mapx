<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use App\Notifications\OrderMessageReceived;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class OrderMessageController extends Controller
{
    public function index(Order $order): JsonResponse
    {
        Gate::authorize('message', $order);

        $messages = $order->messages()
            ->with('user:id,name,role')
            ->get();

        return response()->json(['data' => $messages]);
    }

    public function store(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('message', $order);

        $data = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:3000'],
        ]);

        $sender = $request->user();
        $message = $order->messages()->create([
            'user_id' => $sender->id,
            'message' => trim($data['message']),
        ])->load('user:id,name,role');

        DB::afterCommit(function () use ($order, $message, $sender): void {
            if ($sender->isCustomer()) {
                $recipients = User::query()
                    ->where('role', 'admin')
                    ->when($order->assigned_to, fn ($q) => $q->orWhere('id', $order->assigned_to))
                    ->get();
                foreach ($recipients as $recipient) {
                    if ($recipient->id !== $sender->id) {
                        $recipient->notify(new OrderMessageReceived($order, $message, $sender));
                    }
                }
            } elseif ($order->user && $order->user->id !== $sender->id) {
                $order->user->notify(new OrderMessageReceived($order, $message, $sender));
            }
        });

        return response()->json(['data' => $message], 201);
    }
}
