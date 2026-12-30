<?php

namespace App\Providers;

use App\Contracts\PaymentProviderInterface;
use App\Models\Order;
use App\Models\TokenPackage;
use App\Models\TokenPurchase;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Policies\OrderPolicy;
use App\Policies\TokenPackagePolicy;
use App\Policies\TokenPurchasePolicy;
use App\Policies\WalletPolicy;
use App\Policies\WalletTransactionPolicy;
use App\Services\Payments\PaymentProviderManager;
use App\Services\WalletService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PaymentProviderManager::class);
        $this->app->bind(PaymentProviderInterface::class, fn ($app) => $app->make(PaymentProviderManager::class)->driver());
    }

    public function boot(): void
    {
        Relation::morphMap([
            'wallet' => Wallet::class,
            'order' => Order::class,
            'token_purchase' => TokenPurchase::class,
        ]);

        Gate::policy(Wallet::class, WalletPolicy::class);
        Gate::policy(WalletTransaction::class, WalletTransactionPolicy::class);
        Gate::policy(TokenPurchase::class, TokenPurchasePolicy::class);
        Gate::policy(TokenPackage::class, TokenPackagePolicy::class);
        Gate::policy(Order::class, OrderPolicy::class);

        // Automatically provision a wallet for every newly registered user.
        User::created(function (User $user): void {
            app(WalletService::class)->createForUser($user);
        });

        // Rate limiting for authentication, file uploads, contact, and API abuse prevention.
        RateLimiter::for('login', function (Request $request) {
            $email = strtolower(trim((string) $request->input('email', '')));

            return [
                Limit::perMinute(10)->by($request->ip().'|'.$email),
                Limit::perMinute(30)->by($request->ip()),
            ];
        });

        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('contact', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('uploads', function (Request $request) {
            $key = $request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip();

            return Limit::perMinute(20)->by($key);
        });

        RateLimiter::for('webhook', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
        });

        RateLimiter::for('api', function (Request $request) {
            $key = $request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip();

            return Limit::perMinute(120)->by($key);
        });
    }
}
