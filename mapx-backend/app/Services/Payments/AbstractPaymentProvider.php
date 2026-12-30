<?php

namespace App\Services\Payments;

use App\Contracts\PaymentProviderInterface;

abstract class AbstractPaymentProvider implements PaymentProviderInterface
{
    public function supportsLocalSimulation(): bool
    {
        return false;
    }

    public function signPayload(array $payload): string
    {
        return '';
    }

    /** Header values from Symfony's Request::headers->all() are arrays. */
    protected function headerValue(array $headers, string $key): string
    {
        $headers = array_change_key_case($headers, CASE_LOWER);
        $value = $headers[strtolower($key)] ?? '';

        return is_array($value) ? (string) ($value[0] ?? '') : (string) $value;
    }

    protected function rawPayload(array $payload): string
    {
        if (isset($payload['raw']) && is_string($payload['raw'])) {
            return $payload['raw'];
        }

        return json_encode($payload['data'] ?? $payload) ?: '';
    }
}
