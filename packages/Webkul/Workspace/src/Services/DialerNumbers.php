<?php

namespace Webkul\Workspace\Services;

class DialerNumbers
{
    public static function normalize(?string $value): ?string
    {
        $value = trim($value ?? '');
        if (! preg_match('/^\+?[0-9().\s-]+$/D', $value)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $value);
        if (str_starts_with($value, '00')) {
            $digits = substr($digits, 2);
        } elseif (! str_starts_with($value, '+') && strlen($digits) === 10) {
            $digits = '1'.$digits;
        }

        return preg_match('/^[1-9][0-9]{7,14}$/D', $digits) ? '+'.$digits : null;
    }
}
