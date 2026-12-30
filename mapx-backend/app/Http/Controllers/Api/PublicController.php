<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Service;
use App\Services\OrderFileService;
use App\Services\TokenPackageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicController extends Controller
{
    public function services(): JsonResponse
    {
        $services = Service::query()
            ->active()
            ->orderBy('token_price')
            ->get(['id', 'name', 'slug', 'description', 'category', 'token_price', 'is_custom']);

        return response()->json(['data' => $services]);
    }

    public function tokenPackages(TokenPackageService $packages): JsonResponse
    {
        $items = $packages->all(activeOnly: true)->map(fn ($package) => [
            'id' => $package->id,
            'name' => $package->name,
            'description' => $package->description,
            'price' => $package->price,
            'token_amount' => $package->token_amount,
            'bonus_tokens' => $package->bonus_tokens,
            'total_tokens' => $package->total_tokens,
            'currency' => $package->currency,
        ]);

        return response()->json(['data' => $items]);
    }

    public function fileConfig(OrderFileService $fileService): JsonResponse
    {
        return response()->json(['data' => $fileService->publicConfig()]);
    }

    public function contact(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'subject' => ['required', 'string', 'max:180'],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
        ]);

        AuditLog::create([
            'actor_id' => $request->user()?->id,
            'action' => 'public.contact_submitted',
            'subject_type' => 'contact',
            'subject_id' => null,
            'reason' => "Contact inquiry from {$data['name']} <{$data['email']}>: {$data['subject']}",
            'metadata' => [
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'subject' => $data['subject'],
                'message' => $data['message'],
                'ip' => $request->ip(),
            ],
        ]);

        return response()->json([
            'message' => 'Thank you for contacting MAP X. Our calibration team will reply shortly.',
        ]);
    }
}
