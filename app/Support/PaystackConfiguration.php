<?php

namespace App\Support;

class PaystackConfiguration
{
    public static function isConfigured(): bool
    {
        $secretKey = trim((string) config('services.paystack.secret_key'));

        if ($secretKey === '') {
            return false;
        }

        if (! app()->environment('production')) {
            return true;
        }

        return str_starts_with($secretKey, 'sk_live_')
            || str_starts_with($secretKey, 'rk_live_');
    }
}
