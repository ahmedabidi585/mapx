<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TokenPackageService;
use Illuminate\Http\JsonResponse;

class TokenPackageController extends Controller
{
    public function __construct(private readonly TokenPackageService $packages) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => $this->packages->all(activeOnly: true)->map(fn ($package) => [
                ...$package->toArray(),
                'total_tokens' => $package->total_tokens,
            ]),
        ]);
    }
}
