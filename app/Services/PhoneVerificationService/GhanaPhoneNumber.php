<?php

namespace App\Services\PhoneVerificationService;

class GhanaPhoneNumber
{
    public static function normalize(string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (! is_string($digits)) {
            return null;
        }

        if (strlen($digits) === 10 && preg_match('/^0[2-5]\d{8}$/', $digits)) {
            return '+233'.substr($digits, 1);
        }

        if (strlen($digits) === 12 && preg_match('/^233[2-5]\d{8}$/', $digits)) {
            return '+'.$digits;
        }

        return null;
    }
}
