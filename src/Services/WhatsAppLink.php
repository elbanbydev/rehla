<?php

declare(strict_types=1);

namespace Stepwise\Services;

/**
 * Builds wa.me deep links. wa.me wants digits only, in international
 * format without "+": 201070645696, not +20 107 064 5696.
 */
final class WhatsAppLink
{
    /**
     * Normalise a stored number to wa.me digits, or null when there is
     * nothing dialable. Local numbers (leading 0) pick up the default
     * country code; a leading 00 is treated as an international prefix.
     */
    public static function normalizeNumber(?string $raw, ?string $defaultCountryCode): ?string
    {
        if ($raw === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (is_string($defaultCountryCode) && $defaultCountryCode !== '' && str_starts_with($digits, '0')) {
            $code = preg_replace('/\D+/', '', $defaultCountryCode) ?? '';

            if ($code !== '') {
                $digits = $code.substr($digits, 1);
            }
        }

        if (strlen($digits) < 8) {
            return null;
        }

        return $digits;
    }

    public static function to(?string $rawNumber, string $message, ?string $defaultCountryCode): ?string
    {
        $digits = self::normalizeNumber($rawNumber, $defaultCountryCode);

        if ($digits === null) {
            return null;
        }

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($message);
    }
}
