<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class InsufficientTokenBalanceException extends RuntimeException
{
    public function __construct(
        public readonly int $required,
        public readonly int $available,
        string $message = 'Insufficient token balance.',
    ) {
        parent::__construct($message);
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'required_tokens' => $this->required,
            'available_tokens' => $this->available,
        ], 422);
    }
}
