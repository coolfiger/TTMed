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

    public static function label(?string $type): string
    {
        return self::TYPES[$type] ?? 'ID';
    }

    /** "19850101001", " 1985-0101 001 " → "NID:19850101001". Null when there is no usable number. */
    public static function key(?string $type, ?string $number): ?string
    {
        $n = self::normalise($number);
        if ($n === '' || !isset(self::PREFIX[$type])) return null;
        return self::PREFIX[$type] . ':' . $n;
    }

    public static function normalise(?string $number): string
    {
        return preg_replace('/[^A-Z0-9]/', '', mb_strtoupper((string) $number));
    }

    /** The patient (including archived ones) already holding this ID, if any. */
    public function owner(?string $type, ?string $number, ?int $exceptId = null): ?Patient
    {
        $key = self::key($type, $number);
        if (!$key) return null;
        return Patient::withTrashed()->where('id_key', $key)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->first();
    }

    /** Message for a taken ID, worded for staff. */
    public static function takenMessage(Patient $owner): string
    {
        return 'This ' . self::label($owner->id_type) . " number already exists for {$owner->display_name} ({$owner->patient_number})"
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
            $type = $in['id_type'] ?? null;
            $keys = collect(self::PREFIX)->except($type)->map(fn ($p) => "$p:$idNorm")->values()->all();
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
