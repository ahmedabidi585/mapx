<?php

namespace App\Services\Payments;

use App\Contracts\PaymentProviderInterface;
use InvalidArgumentException;

class PaymentProviderManager
{
    public function driver(?string $name = null): PaymentProviderInterface
    {
        $name ??= (string) config('tokens.payment_provider', 'mock');
        $config = config("tokens.providers.{$name}");

        if (! $config || empty($config['driver'])) {
            throw new InvalidArgumentException("Unknown payment provider [{$name}].");
        }

        return app($config['driver']);
    }
}
