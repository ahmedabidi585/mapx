<?php

namespace App\Services;

use App\Models\TokenPackage;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use RuntimeException;

class TokenPackageService
{
    public function all(bool $activeOnly = false): Collection
    {
        return TokenPackage::query()
            ->when($activeOnly, fn ($q) => $q->active())
            ->orderBy('price')
            ->get();
    }

    public function paginate(int $perPage = 25, bool $activeOnly = false): LengthAwarePaginator
    {
        return TokenPackage::query()
            ->when($activeOnly, fn ($q) => $q->active())
            ->orderBy('price')
            ->paginate($perPage);
    }

    public function create(array $data, User $actor): TokenPackage
    {
        $this->assertAdmin($actor);

        return TokenPackage::create([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'price' => (int) $data['price'],
            'token_amount' => (int) $data['token_amount'],
            'bonus_tokens' => (int) ($data['bonus_tokens'] ?? 0),
            'currency' => $data['currency'] ?? config('tokens.currency'),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
    }

    public function update(TokenPackage $package, array $data, User $actor): TokenPackage
    {
        $this->assertAdmin($actor);

        $package->update(array_filter([
            'name' => $data['name'] ?? null,
            'description' => array_key_exists('description', $data) ? $data['description'] : null,
            'price' => isset($data['price']) ? (int) $data['price'] : null,
            'token_amount' => isset($data['token_amount']) ? (int) $data['token_amount'] : null,
            'bonus_tokens' => isset($data['bonus_tokens']) ? (int) $data['bonus_tokens'] : null,
            'currency' => $data['currency'] ?? null,
            'is_active' => isset($data['is_active']) ? (bool) $data['is_active'] : null,
        ], fn ($value) => $value !== null));

        return $package->refresh();
    }

    /** Soft disable: never delete packages that have purchase history. */
    public function disable(TokenPackage $package, User $actor): TokenPackage
    {
        $this->assertAdmin($actor);
        $package->update(['is_active' => false]);

        return $package->refresh();
    }

    private function assertAdmin(User $actor): void
    {
        if (! $actor->isAdmin()) {
            throw new RuntimeException('Only administrators may manage token packages.', 403);
        }
    }
}
