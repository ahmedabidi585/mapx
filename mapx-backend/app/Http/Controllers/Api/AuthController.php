<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private readonly WalletService $walletService) {}

    public function register(Request $request): JsonResponse
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email', ''))),
            'name' => trim((string) $request->input('name', '')),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'role' => UserRole::CUSTOMER,
        ]);

        $wallet = $this->walletService->createForUser($user);
        $token = $user->createToken('mapx-web')->plainTextToken;

        AuditLog::create([
            'actor_id' => $user->id,
            'action' => 'auth.registered',
            'subject_type' => 'user',
            'subject_id' => $user->id,
            'reason' => "Customer registered ({$user->email})",
            'metadata' => ['ip' => $request->ip()],
        ]);

        return response()->json([
            'token' => $token,
            'user' => $user,
            'wallet' => $wallet,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email', ''))),
        ]);

        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            AuditLog::create([
                'actor_id' => $user?->id,
                'action' => 'auth.login_failed',
                'subject_type' => 'user',
                'subject_id' => $user?->id,
                'reason' => 'Failed login attempt',
                'metadata' => [
                    'email' => $credentials['email'],
                    'ip' => $request->ip(),
                ],
            ]);

            throw ValidationException::withMessages(['email' => 'Invalid credentials.']);
        }

        $wallet = $this->walletService->createForUser($user);
        $token = $user->createToken('mapx-web')->plainTextToken;

        AuditLog::create([
            'actor_id' => $user->id,
            'action' => 'auth.login_succeeded',
            'subject_type' => 'user',
            'subject_id' => $user->id,
            'reason' => 'User signed in',
            'metadata' => ['ip' => $request->ip()],
        ]);

        return response()->json([
            'token' => $token,
            'user' => $user,
            'wallet' => $wallet,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->currentAccessToken()?->delete();

        AuditLog::create([
            'actor_id' => $user->id,
            'action' => 'auth.logout',
            'subject_type' => 'user',
            'subject_id' => $user->id,
            'reason' => 'User signed out from current session',
            'metadata' => ['ip' => $request->ip()],
        ]);

        return response()->json(['message' => 'Logged out.']);
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->tokens()->delete();

        AuditLog::create([
            'actor_id' => $user->id,
            'action' => 'auth.logout_all',
            'subject_type' => 'user',
            'subject_id' => $user->id,
            'reason' => 'Revoked all active authentication tokens',
            'metadata' => ['ip' => $request->ip()],
        ]);

        return response()->json(['message' => 'Signed out from all devices.']);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::min(8)->letters()->numbers()],
        ]);

        $user = $request->user();

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Current password is incorrect.']);
        }

        $currentTokenId = $user->currentAccessToken()?->id;

        $user->update([
            'password' => Hash::make($data['password']),
        ]);

        // Revoke all other sessions immediately so compromised tokens stop working.
        $user->tokens()
            ->when($currentTokenId, fn ($q) => $q->where('id', '!=', $currentTokenId))
            ->delete();

        AuditLog::create([
            'actor_id' => $user->id,
            'action' => 'auth.password_changed',
            'subject_type' => 'user',
            'subject_id' => $user->id,
            'reason' => 'User changed password and revoked other sessions',
            'metadata' => ['ip' => $request->ip()],
        ]);

        return response()->json(['message' => 'Password updated and other sessions revoked.']);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $wallet = $this->walletService->createForUser($user);

        return response()->json([
            'user' => $user,
            'wallet' => $wallet,
        ]);
    }
}
