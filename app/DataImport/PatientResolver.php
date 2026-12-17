<?php

namespace App\DataImport;

use App\Models\Tenant\ExternalPatientLink;
use App\Models\Tenant\Patient;
use App\Patients\PatientIdentity;

/**
 * Finds the TTMed patient a history row belongs to. Tried in order, and the first identifier
 * present decides: TTMed patient number, old-system ID (linked by a patient import), ID number,
 * then exact name + date of birth. Anything ambiguous is an error, never a guess.
 */
class PatientResolver
{
    public const COLUMNS = [
        'patient_number' => ['TTMed patient number', false, 'Best option when you have it', 'PT-000123', ['ttmed_number', 'ttmed_id']],
        'legacy_id' => ['Patient ID in old system', false, 'The same ID used in your patient import', 'C-10234', ['external_id', 'mrn', 'chart_number', 'record_number', 'old_id', 'patient_id', 'client_id', 'customer_id', 'file_number']],
        'id_number' => ['Patient ID number', false, 'National ID, driver\'s permit or passport number', '19840317012', ['national_id', 'nid', 'id_no', 'passport', 'passport_number', 'drivers_permit']],
        'first_name' => ['First name', false, 'With last name and date of birth when there is no ID', 'Asha', ['firstname', 'given_name', 'first']],
        'last_name' => ['Last name', false, 'Also checked against the patient found by number or ID', 'Ramdial', ['lastname', 'surname', 'family_name', 'last']],
        'date_of_birth' => ['Date of birth', false, '', '1984-03-17', ['dob', 'birth_date', 'birthdate']],
    ];

    private array $cache = [];

    /** @return Patient */
    public function resolve(array $in, ImportContext $ctx): Patient
    {
        $number = Values::text($in['patient_number'] ?? '', 40);
        $legacy = Values::text($in['legacy_id'] ?? '', 191);
        $idNum = PatientIdentity::normalise($in['id_number'] ?? '');
        $first = Values::text($in['first_name'] ?? '');
        $last = Values::text($in['last_name'] ?? '');
        $dob = $ctx->values->date($in['date_of_birth'] ?? '', 'Date of birth');

        $cacheKey = implode('|', [$number, $legacy, $idNum, Values::norm($first), Values::norm($last), $dob]);
        if (isset($this->cache[$cacheKey])) return Patient::on('tenant')->findOrFail($this->cache[$cacheKey]);

        if ($number) {
            $pt = Patient::on('tenant')->where('patient_number', $number)->first()
                ?? throw new RowError("No TTMed patient has number {$number}.");
            $via = "patient number {$number}";
        } elseif ($legacy) {
            if (!$ctx->source) throw new RowError('Old-system IDs need the previous system named on this import.');
            $id = ExternalPatientLink::on('tenant')->where('source_id', $ctx->source->id)->where('external_id', $legacy)->value('patient_id');
            $pt = $id ? Patient::on('tenant')->find($id) : null;
            if (!$pt) throw new RowError("No patient was imported from {$ctx->source->name} with ID {$legacy}. Import the patient list first.");
            $via = "old-system ID {$legacy}";
        } elseif ($idNum !== '') {
            $keys = collect(['NID', 'DP', 'PP'])->flatMap(fn ($p) => ["{$p}:{$idNum}", "F{$p}:{$idNum}"])
                ->push('DP:' . preg_replace('/^(\d+)[A-Z]$/', '$1', $idNum))->unique()->all();
            $found = Patient::on('tenant')->whereIn('id_key', $keys)->limit(3)->get();
            if ($found->count() > 1) throw new RowError("ID number {$idNum} matches more than one patient. Use the TTMed patient number.");
            $pt = $found->first() ?? throw new RowError("No TTMed patient has ID number {$idNum}.");
            $via = "ID number {$idNum}";
        } elseif ($first && $last && $dob) {
            $found = Patient::on('tenant')->whereDate('date_of_birth', $dob)
                ->whereRaw('LOWER(TRIM(last_name)) = ?', [mb_strtolower($last)])->get()
                ->filter(fn ($p) => Values::norm($p->first_name) === Values::norm($first));
            if ($found->count() > 1) throw new RowError("More than one {$first} {$last} born {$dob}. Use the TTMed patient number.");
            $pt = $found->first() ?? throw new RowError("No TTMed patient named {$first} {$last} born {$dob}.");
            $via = 'name and date of birth';
        } else {
            throw new RowError('Say which patient this is: TTMed patient number, old-system ID, ID number, or first name + last name + date of birth.');
        }

        // A number that points at someone else is a mistake in the file, not a match.
        if ($last && Values::norm($pt->last_name) !== Values::norm($last)) {
            throw new RowError("{$via} belongs to {$pt->display_name} ({$pt->patient_number}), not {$first} {$last}.");
        }
        if ($dob && $pt->date_of_birth && $pt->date_of_birth->toDateString() !== $dob) {
            throw new RowError("{$via} belongs to {$pt->display_name}, born {$pt->date_of_birth->format('Y-m-d')}, not {$dob}.");
        }
        if (!$pt->is_active) throw new RowError("{$pt->display_name} ({$pt->patient_number}) is marked inactive.");

        $this->cache[$cacheKey] = $pt->id;
        return $pt;
    }
}
