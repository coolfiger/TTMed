<?php

namespace App\Patients;

use App\Models\Tenant\Patient;
use Illuminate\Support\Collection;

/**
 * Identity documents and duplicate checks for patients in the current centre.
 *
 * Hard rule: an ID number (normalised, per document type) belongs to one patient only,
 * enforced here and by a unique index on patients.id_key.
 * Soft rule: likely matches (same name, same surname + date of birth, same phone,
 * same email, same number under another document type) are shown before saving.
 */
class PatientIdentity
{
    public const TYPES = [
        'national_id'    => 'National ID',
        'drivers_permit' => "Driver's permit",
        'passport'       => 'Passport',
    ];

    private const PREFIX = ['national_id' => 'NID', 'drivers_permit' => 'DP', 'passport' => 'PP'];

    /**
     * Default format rules, adjustable in Settings → Patient IDs.
     * National ID: 11 digits (date of birth + 3). Passport: current T&T passports are two letters
     * and six digits; older ones six digits or one letter and six or seven digits.
     * Driver's permit: six digits, often with a letter on the end (733149F) that people sometimes leave off.
     *
     * chars: 'digits', 'digits_letter' (digits, optionally one letter at the end; lengths count the digits)
     * or 'any' (letters and numbers).
     */
    public const CHARS = [
        'digits'        => 'Digits only',
        'digits_letter' => 'Digits, may end in a letter',
        'any'           => 'Letters or numbers',
    ];

    public const DEFAULT_RULES = [
        'national_id'    => ['min' => 11, 'max' => 11, 'chars' => 'digits'],
        'drivers_permit' => ['min' => 6,  'max' => 6,  'chars' => 'digits_letter'],
        'passport'       => ['min' => 6,  'max' => 9,  'chars' => 'any'],
        'foreign'        => ['min' => 4,  'max' => 20, 'chars' => 'any'],
    ];
    public const DEFAULT_OPTIONAL_UNDER = 18;

    public static function label(?string $type): string
    {
        return self::TYPES[$type] ?? 'ID';
    }

    /**
     * "19850101001", " 1985-0101 001 " → "NID:19850101001". Null when there is no usable number.
     * Foreign documents get their own space ("FPP:…"), so a foreign passport never clashes with a T&T one.
     * A T&T driver's permit is matched without its trailing letter: 733149F and 733149 are the same permit.
     */
    public static function key(?string $type, ?string $number, bool $foreign = false): ?string
    {
        $n = self::normalise($number);
        if ($n === '' || !isset(self::PREFIX[$type])) return null;
        if ($type === 'drivers_permit' && !$foreign) $n = preg_replace('/^(\d+)[A-Z]$/', '$1', $n);
        return ($foreign ? 'F' : '') . self::PREFIX[$type] . ':' . $n;
    }

    /** The format rule for a document type (or for any foreign document), from Settings. */
    public static function rule(string $type, bool $foreign = false): array
    {
        $k = $foreign ? 'foreign' : (isset(self::DEFAULT_RULES[$type]) ? $type : 'national_id');
        $d = self::DEFAULT_RULES[$k];
        $s = app(\App\Services\CentreSettingsService::class);
        $min = (int) $s->get("patient_id.$k.min", $d['min']);
        $max = max($min, (int) $s->get("patient_id.$k.max", $d['max']));
        $chars = (string) $s->get("patient_id.$k.chars", $d['chars']);
        return ['min' => $min, 'max' => $max, 'chars' => isset(self::CHARS[$chars]) ? $chars : $d['chars']];
    }

    /** Longest the box should accept, counting the optional trailing letter. */
    public static function maxLength(array $rule): int
    {
        return $rule['max'] + ($rule['chars'] === 'digits_letter' ? 1 : 0);
    }

    /** "11 digits", "6 digits, sometimes with a letter at the end", "6 to 9 letters or numbers". */
    public static function describe(array $rule): string
    {
        $len = $rule['min'] === $rule['max'] ? (string) $rule['min'] : "{$rule['min']} to {$rule['max']}";
        return match ($rule['chars']) {
            'digits'        => "$len digits",
            'digits_letter' => "$len digits, sometimes with a letter at the end",
            default         => "$len letters or numbers",
        };
    }

    /** True when this patient must have an ID (adults, or anyone without a date of birth). */
    public static function required(?string $dateOfBirth): bool
    {
        $s = app(\App\Services\CentreSettingsService::class);
        if (!(bool) $s->get('patient_id.required', true)) return false;
        $under = (int) $s->get('patient_id.optional_under', self::DEFAULT_OPTIONAL_UNDER);
        if ($under <= 0 || !$dateOfBirth) return true;
        try {
            return \Carbon\Carbon::parse($dateOfBirth)->age >= $under;
        } catch (\Throwable) {
            return true;
        }
    }

    /** The reason this ID is not acceptable, or null when it is. Format only; uniqueness is owner(). */
    public static function formatError(?string $type, ?string $number, bool $foreign, ?string $dateOfBirth): ?string
    {
        $raw = (string) $number;
        if (trim($raw) === '') {
            if (!self::required($dateOfBirth)) return null;
            $under = (int) app(\App\Services\CentreSettingsService::class)->get('patient_id.optional_under', self::DEFAULT_OPTIONAL_UNDER);
            return 'Enter an ID number.' . ($under > 0 ? " It is only optional for patients under {$under} (enter their date of birth)." : '');
        }
        if (!isset(self::TYPES[$type])) return 'Choose the type of ID.';
        if (!preg_match('/^[A-Za-z0-9]+$/', $raw)) return 'Use letters and numbers only: no spaces, dashes or other symbols.';
        $rule = self::rule($type, $foreign);
        $label = $foreign ? 'A foreign ' . mb_strtolower(self::label($type)) . ' number' : 'A Trinidad and Tobago ' . self::label($type) . ' number';
        if ($rule['chars'] === 'digits' && !ctype_digit($raw)) return "$label is digits only.";
        if ($rule['chars'] === 'digits_letter' && !preg_match('/^\d+[A-Za-z]?$/', $raw)) {
            return "$label is digits, with at most one letter at the end (like 733149F).";
        }
        $len = strlen($rule['chars'] === 'digits_letter' ? rtrim($raw, 'A..Za..z') : $raw);
        if ($len < $rule['min'] || $len > $rule['max']) {
            return "$label is " . self::describe($rule) . " (this one has $len)."
                . ($foreign ? '' : ' If the patient is not from Trinidad and Tobago, tick Foreign resident.');
        }
        return null;
    }

    public static function normalise(?string $number): string
    {
        return preg_replace('/[^A-Z0-9]/', '', mb_strtoupper((string) $number));
    }

    /** The patient (including archived ones) already holding this ID, if any. */
    public function owner(?string $type, ?string $number, ?int $exceptId = null, bool $foreign = false): ?Patient
    {
        $key = self::key($type, $number, $foreign);
        if (!$key) return null;
        return Patient::withTrashed()->where('id_key', $key)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->first();
    }

    /** Message for a taken ID, worded for staff. */
    public static function takenMessage(Patient $owner): string
    {
        return 'This ' . ($owner->id_foreign ? 'foreign ' : '') . self::label($owner->id_type) . " number already exists for {$owner->display_name} ({$owner->patient_number})"
            . ($owner->trashed() ? ', whose file is archived. Restore that file instead of creating a new one.' : '.');
    }

    /**
     * Patients who may be the same person, each with the reasons they matched.
     *
     * @return Collection<int, array{patient: Patient, reasons: string[]}>
     */
    public function possibleMatches(array $in, ?int $exceptId = null): Collection
    {
        $first = trim((string) ($in['first_name'] ?? ''));
        $last  = trim((string) ($in['last_name'] ?? ''));
        $dob   = $in['date_of_birth'] ?? null;
        $phones = array_values(array_filter(array_map([self::class, 'phoneTail'], [$in['phone_primary'] ?? null, $in['phone_secondary'] ?? null])));
        $email = mb_strtolower(trim((string) ($in['email'] ?? '')));
        $idNorm = self::normalise($in['id_number'] ?? null);

        $base = fn () => Patient::query()->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId));
        $hits = [];
        $add = function ($patients, string $reason) use (&$hits) {
            foreach ($patients as $p) {
                $hits[$p->id] ??= ['patient' => $p, 'reasons' => []];
                if (!in_array($reason, $hits[$p->id]['reasons'], true)) $hits[$p->id]['reasons'][] = $reason;
            }
        };
        $lower = fn ($col) => "LOWER(TRIM($col))";

        if ($first !== '' && $last !== '') {
            $add($base()->whereRaw($lower('first_name') . ' = ?', [mb_strtolower($first)])
                ->whereRaw($lower('last_name') . ' = ?', [mb_strtolower($last)])->limit(10)->get(), 'Same name');
        }
        if ($last !== '' && $dob) {
            $add($base()->whereRaw($lower('last_name') . ' = ?', [mb_strtolower($last)])
                ->whereDate('date_of_birth', $dob)->limit(10)->get(), 'Same surname and date of birth');
        }
        if ($first !== '' && $last !== '' && mb_strlen($first) >= 3) {
            // Similar first name (Jon / Jonathan / Johnathan share the first three letters) with the same surname,
            // only counted when nothing contradicts it (no different date of birth on file).
            $add($base()->whereRaw($lower('last_name') . ' = ?', [mb_strtolower($last)])
                ->whereRaw($lower('first_name') . ' LIKE ?', [mb_strtolower(mb_substr($first, 0, 3)) . '%'])
                ->when($dob, fn ($q) => $q->where(fn ($w) => $w->whereNull('date_of_birth')->orWhereDate('date_of_birth', $dob)))
                ->limit(10)->get(), 'Similar name');
        }
        $digits = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(%s, '-', ''), ' ', ''), '(', ''), ')', ''), '+', ''), '.', '')";
        foreach ($phones as $tail) {
            $add($base()->where(fn ($q) => $q
                ->whereRaw('SUBSTR(' . sprintf($digits, 'phone_primary') . ', -7) = ?', [$tail])
                ->orWhereRaw('SUBSTR(' . sprintf($digits, 'phone_secondary') . ', -7) = ?', [$tail]))
                ->limit(10)->get(), 'Same phone number');
        }
        if ($email !== '') {
            $add($base()->whereRaw($lower('email') . ' = ?', [$email])->limit(10)->get(), 'Same email');
        }
        if ($idNorm !== '') {
            // Same number recorded under a different document type (wrong type picked, or a typo).
            $own = self::key($in['id_type'] ?? null, $idNorm, (bool) ($in['id_foreign'] ?? false));
            $keys = collect(self::PREFIX)->flatMap(fn ($p) => ["$p:$idNorm", "F$p:$idNorm"])->reject(fn ($k) => $k === $own)->values()->all();
            $add($base()->whereIn('id_key', $keys)->limit(10)->get(), 'Same ID number under another document type');
        }

        foreach ($hits as &$h) {
            if (in_array('Same name', $h['reasons'], true)) $h['reasons'] = array_values(array_diff($h['reasons'], ['Similar name']));
        }
        unset($h);

        return collect($hits)->values()
            ->sortByDesc(fn ($h) => count($h['reasons']))->values()->take(10);
    }

    /** Last 7 digits, so 868-555-0101, (868) 5550101 and 5550101 all match. */
    public static function phoneTail(?string $phone): ?string
    {
        $d = preg_replace('/\D/', '', (string) $phone);
        return strlen($d) >= 7 ? substr($d, -7) : null;
    }
}
