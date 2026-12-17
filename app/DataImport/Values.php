<?php

namespace App\DataImport;

use Carbon\CarbonImmutable;

/**
 * Cleans the values people actually put in spreadsheets: dates in several layouts, money with
 * $ and commas, yes/no in its many spellings. Every parser either returns a clean value or throws
 * RowError with a message a receptionist can act on.
 */
class Values
{
    /** @param string $order day/month order for ambiguous dates like 03/04/2020: dmy (T&T) or mdy */
    public function __construct(private string $order = 'dmy') {}

    public static function text(mixed $v, int $max = 255): ?string
    {
        $v = trim(preg_replace('/\s+/u', ' ', (string) $v));
        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    /** Multi-line text (notes): keeps line breaks. */
    public static function longText(mixed $v, int $max = 5000): ?string
    {
        $v = trim(str_replace("\r\n", "\n", (string) $v));
        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    public function date(mixed $v, string $field, bool $allowFuture = false): ?string
    {
        $v = trim((string) $v);
        if ($v === '') return null;
        $d = $this->parseDate($v);
        if (!$d) throw new RowError("{$field} '{$v}' is not a date. Use YYYY-MM-DD or " . ($this->order === 'mdy' ? 'MM/DD/YYYY' : 'DD/MM/YYYY') . '.');
        if ($d->year < 1880) throw new RowError("{$field} {$d->toDateString()} is too far in the past.");
        if (!$allowFuture && $d->startOfDay()->gt(today())) throw new RowError("{$field} {$d->toDateString()} is in the future.");
        return $d->toDateString();
    }

    public function dateTime(mixed $v, string $field): ?string
    {
        $v = trim((string) $v);
        if ($v === '') return null;
        $time = null;
        if (preg_match('/^(.*?)[ T](\d{1,2}):(\d{2})(?::(\d{2}))?\s*([ap]\.?m\.?)?$/i', $v, $m)) {
            [$v, $h, $i] = [trim($m[1]), (int) $m[2], (int) $m[3]];
            if (!empty($m[5])) {
                $pm = str_starts_with(strtolower($m[5]), 'p');
                if ($h === 12) $h = $pm ? 12 : 0; elseif ($pm) $h += 12;
            }
            if ($h > 23 || $i > 59) throw new RowError("{$field} has an impossible time.");
            $time = [$h, $i];
        }
        $d = $this->date($v, $field);
        $dt = CarbonImmutable::parse($d)->setTime($time[0] ?? 9, $time[1] ?? 0);
        if ($dt->gt(now()->addMinutes(5))) throw new RowError("{$field} {$dt->format('Y-m-d H:i')} is in the future.");
        return $dt->format('Y-m-d H:i:s');
    }

    private function parseDate(string $v): ?CarbonImmutable
    {
        try {
            // Excel serial day numbers (a date cell exported as a number).
            if (preg_match('/^\d{5}(\.\d+)?$/', $v) && (float) $v > 10000 && (float) $v < 80000) {
                return CarbonImmutable::create(1899, 12, 30)->addDays((int) $v);
            }
            if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/', $v, $m)) {
                return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? CarbonImmutable::create((int) $m[1], (int) $m[2], (int) $m[3]) : null;
            }
            if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2}|\d{4})$/', $v, $m)) {
                [$a, $b, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
                if ($y < 100) $y += $y > (int) date('y') ? 1900 : 2000;
                [$day, $month] = $this->order === 'mdy' ? [$b, $a] : [$a, $b];
                return checkdate($month, $day, $y) ? CarbonImmutable::create($y, $month, $day) : null;
            }
            if (preg_match('/^\d{4}$/', $v)) return null; // a bare year is not a date
            // "3 Apr 2020", "April 3, 2020", "03-Apr-2020"
            if (preg_match('/[a-z]{3,}/i', $v)) {
                $d = CarbonImmutable::parse($v);
                return $d;
            }
        } catch (\Throwable) {}
        return null;
    }

    public static function money(mixed $v, string $field): ?int
    {
        $v = trim(str_ireplace([',', '$', 'TTD', 'TT', ' '], '', (string) $v));
        if ($v === '') return null;
        if (!is_numeric($v) || (float) $v < 0) throw new RowError("{$field} '{$v}' is not an amount.");
        return (int) round((float) $v * 100);
    }

    public static function int(mixed $v, string $field, int $min = 0, ?int $max = null): ?int
    {
        $v = trim(str_replace(',', '', (string) $v));
        if ($v === '') return null;
        if (preg_match('/^\d+\.0+$/', $v)) $v = strstr($v, '.', true);
        if (!preg_match('/^-?\d+$/', $v)) throw new RowError("{$field} '{$v}' must be a whole number.");
        $n = (int) $v;
        if ($n < $min || ($max !== null && $n > $max)) throw new RowError("{$field} {$n} is outside the allowed range" . ($max !== null ? " ({$min} to {$max})." : '.'));
        return $n;
    }

    public static function decimal(mixed $v, string $field, float $min, float $max): ?float
    {
        $v = trim((string) $v);
        if ($v === '') return null;
        if (!is_numeric($v)) throw new RowError("{$field} '{$v}' must be a number.");
        $n = (float) $v;
        if ($n < $min || $n > $max) throw new RowError("{$field} {$n} looks wrong (expected {$min} to {$max}).");
        return $n;
    }

    /** null when blank, so callers can apply their own default. */
    public static function bool(mixed $v, string $field): ?bool
    {
        $v = strtolower(trim((string) $v));
        if ($v === '') return null;
        if (in_array($v, ['1', 'y', 'yes', 'true', 'x', 'active', 'current', 'on'], true)) return true;
        if (in_array($v, ['0', 'n', 'no', 'false', 'inactive', 'past', 'stopped', 'off'], true)) return false;
        throw new RowError("{$field} '{$v}' should be yes or no.");
    }

    /** Maps a free-text value onto one of the allowed keys (matching key or label, any case). */
    public static function choice(mixed $v, string $field, array $options, array $aliases = []): ?string
    {
        $raw = trim((string) $v);
        if ($raw === '') return null;
        $k = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $raw));
        $k = trim($k, '_');
        if (isset($aliases[$k])) return $aliases[$k];
        foreach ($options as $key => $label) {
            if ($k === $key || $k === strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', (string) $label), '_'))) return $key;
        }
        throw new RowError("{$field} '{$raw}' must be one of: " . implode(', ', array_keys($options)) . '.');
    }

    public static function norm(?string $s): string
    {
        $s = mb_strtolower(trim((string) $s));
        $s = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s;
        return preg_replace('/[^a-z0-9]/', '', $s);
    }
}
