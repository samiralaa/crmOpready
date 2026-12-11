<?php

declare(strict_types=1);

namespace Modules\Messaging\Services;

/**
 * WhatsApp identifies people by their number in international form, digits
 * only (e.g. 966501234567). CRM records hold numbers as people typed them.
 */
final class Phone
{
    /**
     * "+966 50 123 4567", "00966501234567", "0501234567" → "966501234567".
     */
    public static function normalize(?string $raw, string $countryCode): string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw) ?? '';

        if (str_starts_with($digits, '00')) {
            return substr($digits, 2);
        }

        if (str_starts_with($digits, '0') && $countryCode !== '') {
            return $countryCode.substr($digits, 1);
        }

        return $digits;
    }

    /**
     * Ways the same number may have been typed into a CRM record.
     *
     * @return list<string>
     */
    public static function variants(string $waId, string $countryCode): array
    {
        $variants = ['+'.$waId, $waId, '00'.$waId];

        if ($countryCode !== '' && str_starts_with($waId, $countryCode)) {
            $national = substr($waId, strlen($countryCode));
            $variants[] = '0'.$national;
            $variants[] = $national;
            $variants[] = '+'.$countryCode.' '.$national;
        }

        return array_values(array_unique($variants));
    }
}
