<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\WalletService;
use Illuminate\Console\Command;

class EnsureWalletsCommand extends Command
{
    protected $signature = 'mapx:ensure-wallets';

    protected $description = 'Create MAP X wallets for all registered users that do not have one yet.';

    public function handle(WalletService $wallets): int
    {
        $count = 0;

        User::query()->whereDoesntHave('wallet')->chunkById(200, function ($users) use ($wallets, &$count): void {
            foreach ($users as $user) {
                $wallets->createForUser($user);
                $count++;
            }
        });

        $this->info("Ensured wallets for {$count} user(s).");

        return self::SUCCESS;
    }
}
