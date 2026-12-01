<?php

namespace App\Integrations\Records;

use App\Models\Tenant\ExternalPatientLink;
use App\Models\Tenant\Patient;

/**
 * Decides which TTMed patient (if any) an incoming patient record belongs to.
 *
 *   linked    this external id was linked before                       → safe to import
 *   matched   national ID + DOB agree, or exact name + DOB (unique)    → safe to import
 *   possible  partial agreement (surname/DOB/phone)                    → a person must decide
 *   conflict  identifiers disagree (same national ID, different DOB…)  → a person must decide
 *   new       nothing similar                                          → creates a new patient
 */
class PatientMatcher
{
    public const DEMOGRAPHICS = ['first_name', 'last_name', 'middle_name', 'gender', 'date_of_birth', 'national_id',
        'passport_number', 'phone_primary', 'email', 'address', 'city', 'blood_type'];

    /** @return array{status:string, patient_id:?int, score:int, reason:string} */
    public function match(int $sourceId, string $externalId, array $p): array
    {
        $link = ExternalPatientLink::on('tenant')->where('source_id', $sourceId)->where('external_id', $externalId)->first();
        if ($link && Patient::on('tenant')->whereKey($link->patient_id)->exists()) {
            return $this->r('linked', $link->patient_id, 100, 'Previously linked to this TTMed patient');
        }

        $dob = $p['date_of_birth'] ?? null;
        $nid = self::nid($p['national_id'] ?? null);

        if ($nid) {
            $byNid = Patient::on('tenant')->where(fn ($q) => $q
                ->whereIn('national_id', array_unique([$p['national_id'], $nid]))
                ->orWhereRaw("REPLACE(REPLACE(UPPER(national_id), '-', ''), ' ', '') = ?", [$nid]))->get();
            if ($byNid->count() === 1) {
                $pt = $byNid->first();
                if ($dob && $pt->date_of_birth && $pt->date_of_birth->toDateString() !== $dob) {
                    return $this->r('conflict', $pt->id, 60, 'National ID matches but date of birth differs');
                }
                return $this->r('matched', $pt->id, 100, 'National ID' . ($dob ? ' and date of birth' : '') . ' match');
            }
            if ($byNid->count() > 1) {
                return $this->r('conflict', $byNid->first()->id, 50, 'National ID is on more than one TTMed patient');
            }
        }

        $first = self::norm($p['first_name'] ?? '');
        $last = self::norm($p['last_name'] ?? '');
        if ($dob && $last) {
            $sameDob = Patient::on('tenant')->whereDate('date_of_birth', $dob)->get();
            $exact = $sameDob->filter(fn ($pt) => self::norm($pt->last_name) === $last && self::norm($pt->first_name) === $first);
            if ($exact->count() === 1) {
                $pt = $exact->first();
                $ptNid = self::nid($pt->national_id);
                if ($nid && $ptNid && $nid !== $ptNid) {
                    return $this->r('conflict', $pt->id, 55, 'Name and date of birth match but national IDs differ');
                }
                return $this->r('matched', $pt->id, 90, 'Name and date of birth match');
            }
            if ($exact->count() > 1) {
                return $this->r('possible', $exact->first()->id, 70, 'More than one patient with this name and date of birth');
            }
            $phone = self::phone($p['phone_primary'] ?? null);
            $surname = $sameDob->first(fn ($pt) => self::norm($pt->last_name) === $last);
            if ($surname) {
                $why = $phone && self::phone($surname->phone_primary) === $phone ? 'Surname, date of birth and phone match' : 'Surname and date of birth match';
                return $this->r('possible', $surname->id, $phone ? 75 : 65, $why);
            }
            if ($phone) {
                $byPhone = $sameDob->first(fn ($pt) => self::phone($pt->phone_primary) === $phone);
                if ($byPhone) return $this->r('possible', $byPhone->id, 60, 'Date of birth and phone match, name differs');
            }
        }

        // Same name but different or missing date of birth: likely a typo or a namesake. A person decides.
        if ($first && $last) {
            $sameName = Patient::on('tenant')->whereRaw('LOWER(last_name) = ?', [mb_strtolower(trim($p['last_name']))])->limit(50)->get()
                ->first(fn ($pt) => self::norm($pt->first_name) === $first && self::norm($pt->last_name) === $last);
            if ($sameName) {
                return $this->r('possible', $sameName->id, 50, $dob ? 'Same name, different date of birth' : 'Same name, no date of birth to compare');
            }
        }

        return $this->r('new', null, 0, 'No matching TTMed patient');
    }

    /** Fields where both systems have a value and the values differ. */
    public function differences(Patient $pt, array $p): array
    {
        $diff = [];
        foreach (self::DEMOGRAPHICS as $f) {
            if (!isset($p[$f]) || $p[$f] === '') continue;
            $ours = $pt->{$f};
            if ($ours instanceof \DateTimeInterface) $ours = $ours->format('Y-m-d');
            if ($ours === null || $ours === '') continue;
            $a = $f === 'phone_primary' ? self::phone($ours) : ($f === 'national_id' ? self::nid($ours) : self::norm((string) $ours));
            $b = $f === 'phone_primary' ? self::phone($p[$f]) : ($f === 'national_id' ? self::nid($p[$f]) : self::norm((string) $p[$f]));
            if ($a !== $b) $diff[$f] = ['ttmed' => (string) $ours, 'external' => (string) $p[$f]];
        }
        return $diff;
    }

    public static function norm(?string $s): string
    {
        $s = mb_strtolower(trim((string) $s));
        $s = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s;
        return preg_replace('/[^a-z0-9]/', '', $s);
    }

    public static function nid(?string $s): ?string
    {
        $v = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $s));
        return $v !== '' ? $v : null;
    }

    public static function phone(?string $s): ?string
    {
        $d = preg_replace('/\D/', '', (string) $s);
        return strlen($d) >= 7 ? substr($d, -7) : null;
    }

    private function r(string $status, ?int $id, int $score, string $reason): array
    {
        return ['status' => $status, 'patient_id' => $id, 'score' => $score, 'reason' => $reason];
    }
}
