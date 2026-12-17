<?php

namespace App\Support;

/**
 * Patient phone numbers.
 *
 * Stored in E.164 (+18687771234): digits only after a plus, the form SMS gateways take as-is
 * and WhatsApp takes without the plus. Dashes are for display only (1-868-777-1234) and are
 * never stored, so nothing downstream has to strip them.
 *
 * Staff type the local part (777-1234) and the country's code is added from the patient's
 * country. A full number with its code (868-777-1234, 1-868-777-1234, +44 7911 123456)
 * is accepted too, for patients whose phone is from another country.
 */
class PhoneNumber
{
    /**
     * Country => [code, local digits]. For the Caribbean the code includes the area code,
     * so the local part is the 7-digit number people actually say (777-1234).
     * Local digits null means the length varies; 6 to 12 digits are accepted.
     */
    public const COUNTRIES = [
        'Trinidad and Tobago' => ['1868', 7],
        'Anguilla' => ['1264', 7],
        'Antigua and Barbuda' => ['1268', 7],
        'Bahamas' => ['1242', 7],
        'Barbados' => ['1246', 7],
        'Belize' => ['501', 7],
        'Bermuda' => ['1441', 7],
        'British Virgin Islands' => ['1284', 7],
        'Cayman Islands' => ['1345', 7],
        'Cuba' => ['53', null],
        'Dominica' => ['1767', 7],
        'Dominican Republic' => ['1', 10],
        'Grenada' => ['1473', 7],
        'Guyana' => ['592', 7],
        'Haiti' => ['509', 8],
        'Jamaica' => ['1876', 7],
        'Montserrat' => ['1664', 7],
        'Puerto Rico' => ['1787', 7],
        'Saint Kitts and Nevis' => ['1869', 7],
        'Saint Lucia' => ['1758', 7],
        'Saint Vincent and the Grenadines' => ['1784', 7],
        'Suriname' => ['597', null],
        'Turks and Caicos Islands' => ['1649', 7],
        'US Virgin Islands' => ['1340', 7],
        'Venezuela' => ['58', 10],
        'Brazil' => ['55', null],
        'Colombia' => ['57', 10],
        'Canada' => ['1', 10],
        'United States' => ['1', 10],
        'United Kingdom' => ['44', null],
        'Ireland' => ['353', null],
        'France' => ['33', 9],
        'Germany' => ['49', null],
        'Netherlands' => ['31', 9],
        'Spain' => ['34', 9],
        'Australia' => ['61', 9],
        'Bangladesh' => ['880', null],
        'China' => ['86', null],
        'India' => ['91', 10],
        'Pakistan' => ['92', 10],
        'Philippines' => ['63', 10],
        'Ghana' => ['233', 9],
        'Nigeria' => ['234', null],
    ];

    public const DEFAULT_COUNTRY = 'Trinidad and Tobago';

    /** Country names for a dropdown, Trinidad and Tobago first. */
    public static function countries(): array
    {
        return array_keys(self::COUNTRIES);
    }

    private static function def(?string $country): ?array
    {
        $country = trim((string) $country);
        if ($country === '') return self::COUNTRIES[self::DEFAULT_COUNTRY];
        foreach (self::COUNTRIES as $name => $d) if (strcasecmp($name, $country) === 0) return $d;
        return null;
    }

    /** What is added in front of a local number, for the label beside the box: "1-868", "+44". Null for an unlisted country. */
    public static function prefixLabel(?string $country): ?string
    {
        $d = self::def($country);
        if (!$d) return null;
        return str_starts_with($d[0], '1') ? ($d[0] === '1' ? '1' : '1-' . substr($d[0], 1)) : '+' . $d[0];
    }

    /** Example of the local part for the placeholder. */
    public static function placeholder(?string $country): string
    {
        $d = self::def($country);
        return match ($d[1] ?? null) { 7 => '777-1234', 10 => '555-123-4567', default => 'Number without the country code' };
    }

    /**
     * Turn what was typed into E.164 (+18687771234). Empty gives null. Anything that can't be
     * read as a phone number gives false, so the caller can show an error.
     */
    public static function normalize(?string $input, ?string $country = null): string|false|null
    {
        $raw = trim((string) $input);
        if ($raw === '') return null;
        if (preg_match('/[a-z]/i', preg_replace('/\b(ext|x)\.?\s*\d+$/i', '', $raw))) return false;
        $digits = preg_replace('/\D/', '', $raw);
        if ($digits === '') return false;

        // Already international: +44..., 0044..., 011 44...
        if (str_starts_with($raw, '+')) return self::checkFull($digits);
        if (str_starts_with($digits, '00')) return self::checkFull(substr($digits, 2));
        if (str_starts_with($digits, '011') && strlen($digits) > 13) return self::checkFull(substr($digits, 3));

        $d = self::def($country);
        if (!$d) return false; // unlisted country: the full number with + is needed
        [$code, $len] = $d;

        if (str_starts_with($code, '1')) {
            // North American numbering: 7-digit local, 10 with area code, 11 with the leading 1.
            $n = strlen($digits);
            if ($len === 7 && $n === 7) return '+' . $code . $digits;
            if ($n === 10) return self::checkNanp('1' . $digits);
            if ($n === 11 && $digits[0] === '1') return self::checkNanp($digits);
            return false;
        }

        // Elsewhere: drop a domestic trunk 0, then add the code unless it is already there.
        if (str_starts_with($digits, $code) && strlen($digits) - strlen($code) >= 6 && ($len === null || strlen($digits) - strlen($code) === $len)) {
            return self::checkFull($digits);
        }
        $local = ltrim($digits, '0');
        if ($len !== null ? strlen($local) !== $len : (strlen($local) < 6 || strlen($local) > 12)) return false;
        return self::checkFull($code . $local);
    }

    private static function checkNanp(string $digits): string|false
    {
        // 1 + area code (2-9xx) + exchange (2-9xx) + 4 digits
        return preg_match('/^1[2-9]\d{2}[2-9]\d{6}$/', $digits) ? '+' . $digits : false;
    }

    private static function checkFull(string $digits): string|false
    {
        if (str_starts_with($digits, '1')) return strlen($digits) === 11 ? self::checkNanp($digits) : false;
        return strlen($digits) >= 8 && strlen($digits) <= 15 && $digits[0] !== '0' ? '+' . $digits : false;
    }

    /** Whether a stored value is already in E.164. */
    public static function isE164(?string $value): bool
    {
        return (bool) preg_match('/^\+[1-9]\d{7,14}$/', (string) $value);
    }

    /** For people: 1-868-777-1234, or +44 7911123456 outside North America. Old unconverted values are shown as they are. */
    public static function display(?string $value): string
    {
        $v = (string) $value;
        if (!self::isE164($v)) return $v;
        $d = substr($v, 1);
        if (strlen($d) === 11 && $d[0] === '1') return '1-' . substr($d, 1, 3) . '-' . substr($d, 4, 3) . '-' . substr($d, 7);
        $code = self::codeOf($d);
        return $code ? '+' . $code . ' ' . substr($d, strlen($code)) : $v;
    }

    /** The part staff edit, given the patient's country: 777-1234 for a Trinidad number, the full display form otherwise. */
    public static function local(?string $value, ?string $country): string
    {
        $v = (string) $value;
        if (!self::isE164($v)) return $v;
        $d = self::def($country);
        $digits = substr($v, 1);
        if ($d && str_starts_with($digits, $d[0])) {
            $rest = substr($digits, strlen($d[0]));
            if ($d[1] === null || strlen($rest) === $d[1]) {
                if (!str_starts_with($d[0], '1')) return $rest;
                return match (strlen($rest)) {
                    7 => substr($rest, 0, 3) . '-' . substr($rest, 3),
                    10 => substr($rest, 0, 3) . '-' . substr($rest, 3, 3) . '-' . substr($rest, 6),
                    default => $rest,
                };
            }
        }
        return self::display($v); // a number from elsewhere stays whole; normalize() reads it back
    }

    /** Digits only, as WhatsApp's API wants them (18687771234). Null if the number isn't usable. */
    public static function forWhatsApp(?string $value): ?string
    {
        return self::isE164($value) ? substr($value, 1) : null;
    }

    /** E.164 with the plus, as SMS gateways want it. Null if the number isn't usable. */
    public static function forSms(?string $value): ?string
    {
        return self::isE164($value) ? $value : null;
    }

    private static function codeOf(string $digits): ?string
    {
        $codes = array_unique(array_map(fn ($d) => $d[0], self::COUNTRIES));
        usort($codes, fn ($a, $b) => strlen($b) <=> strlen($a));
        foreach ($codes as $c) if (str_starts_with($digits, $c)) return $c;
        // Unlisted country: guess a 2-digit code for spacing only; the stored value is unaffected.
        return substr($digits, 0, 2);
    }

    /** Laravel validation rule for a phone field, read against the given country. */
    public static function rule(?string $country): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($country) {
            if (self::normalize(is_scalar($value) ? (string) $value : '', $country) === false) {
                $fail(self::def($country)
                    ? 'Enter the phone number as ' . self::placeholder($country) . ', or the full number with its country code.'
                    : 'Enter the full phone number with its country code, starting with +.');
            }
        };
    }
}
