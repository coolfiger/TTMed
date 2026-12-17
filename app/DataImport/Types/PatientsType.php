<?php

namespace App\DataImport\Types;

use App\DataImport\ImportContext;
use App\DataImport\ImportType;
use App\DataImport\RowError;
use App\DataImport\Values;
use App\Models\Tenant\Branch;
use App\Models\Tenant\DataImportRow;
use App\Models\Tenant\ExternalPatientLink;
use App\Models\Tenant\InsuranceProvider;
use App\Models\Tenant\Patient;
use App\Patients\PatientIdentity;
use App\Services\AuditService;
use App\Services\PatientNumberService;
use Illuminate\Support\Facades\DB;

/**
 * Patients (the centre's clients). Duplicate rules, strictest first:
 *   same ID number as a TTMed patient      → already in TTMed (or a decision if the names differ)
 *   legacy ID linked by an earlier import   → already in TTMed
 *   any likely match (name, surname + date of birth, phone, email, ID under another type)
 *                                            → a person decides: link, import as new, or skip
 * An existing patient is never changed. Linking only records that the old system's ID belongs to
 * that TTMed patient, so later history files attach to the right person.
 */
class PatientsType extends ImportType
{
    private const LISTS = ['allergies' => ['patient_allergies', 'allergen', 150], 'conditions' => ['patient_conditions', 'condition_name', 200],
        'medications' => ['patient_medications', 'medication_name', 150]];

    public function key(): string { return 'patients'; }
    public function label(): string { return 'Patients'; }
    public function group(): string { return 'Patients'; }
    public function description(): string
    {
        return 'Patient records with contact details and ID. Optional lists of allergies, conditions and current medicines are added for new patients.';
    }
    public function permissions(): array { return ['patients.create']; }
    public function usesSource(): bool { return true; }

    public function columns(): array
    {
        return [
            'legacy_id' => ['Patient ID in old system', false, 'Their number in your previous system. Lets history files find this patient later.', 'C-10234', ['external_id', 'mrn', 'chart_number', 'record_number', 'old_id', 'patient_id', 'client_id', 'customer_id', 'file_number']],
            'title' => ['Title', false, 'Mr, Mrs, Ms, Dr…', 'Mrs', []],
            'first_name' => ['First name', true, '', 'Asha', ['firstname', 'given_name', 'forename', 'first']],
            'middle_name' => ['Middle name', false, '', '', ['middlename', 'middle']],
            'last_name' => ['Last name', true, '', 'Ramdial', ['lastname', 'surname', 'family_name', 'last']],
            'gender' => ['Sex', false, 'M, F or O (Male / Female also accepted)', 'F', ['sex']],
            'date_of_birth' => ['Date of birth', false, 'YYYY-MM-DD or DD/MM/YYYY', '1984-03-17', ['dob', 'birth_date', 'birthdate', 'birthday']],
            'id_type' => ['ID type', false, 'national_id, drivers_permit or passport. Blank: an 11-digit number is taken as a national ID.', 'national_id', ['id_document', 'document_type']],
            'id_number' => ['ID number', false, 'Letters and numbers only', '19840317012', ['id_no', 'identification_number']],
            'national_id' => ['National ID', false, 'Use instead of id_type + id_number if your file has separate ID columns', '', ['nid', 'national_id_number']],
            'drivers_permit' => ["Driver's permit", false, '', '', ['driver_s_permit', 'drivers_license', 'drivers_licence', 'permit_number']],
            'passport_number' => ['Passport', false, '', '', ['passport', 'passport_no']],
            'id_foreign' => ['Foreign ID', false, 'yes if the ID was issued outside Trinidad and Tobago', 'no', ['foreign', 'foreign_resident']],
            'phone_primary' => ['Phone', false, 'Local numbers get the country code from the Country column (Trinidad and Tobago if blank)', '868-555-0142', ['phone', 'mobile', 'cell', 'telephone', 'contact_number', 'phone_number']],
            'phone_secondary' => ['Second phone', false, '', '', ['phone2', 'home_phone', 'work_phone', 'alternate_phone']],
            'email' => ['Email', false, '', 'asha@example.com', ['email_address', 'e_mail']],
            'address' => ['Address', false, '', '12 Ariapita Ave', ['street', 'address_line', 'address_1', 'home_address']],
            'city' => ['City / town', false, '', 'Woodbrook', ['town', 'village', 'area']],
            'country' => ['Country', false, '', 'Trinidad and Tobago', []],
            'occupation' => ['Occupation', false, '', 'Teacher', ['job', 'profession']],
            'employer' => ['Employer', false, '', '', ['company', 'workplace']],
            'marital_status' => ['Marital status', false, 'single, married, divorced, widowed…', 'married', ['marital']],
            'blood_type' => ['Blood type', false, 'A+, O-, AB+…', 'O+', ['blood_group']],
            'insurance_provider' => ['Insurance company', false, 'Name or code of an insurer already set up in TTMed', 'Sagicor', ['insurer', 'insurance', 'insurance_company']],
            'insurance_policy_number' => ['Policy number', false, '', 'SG-449120', ['policy_number', 'policy', 'member_number', 'insurance_number']],
            'insurance_group_number' => ['Group number', false, '', '', ['group_number']],
            'branch' => ['Branch', false, 'Branch name. Blank: the branch chosen for this import.', '', ['location', 'clinic']],
            'allergies' => ['Allergies', false, 'Separate several with ; (new patients only)', 'Penicillin; Shellfish', ['allergy', 'known_allergies']],
            'conditions' => ['Conditions', false, 'Separate several with ; (new patients only)', 'Hypertension; Asthma', ['diagnoses', 'problems', 'medical_conditions']],
            'medications' => ['Current medicines', false, 'Separate several with ; (new patients only)', 'Amlodipine 5mg', ['current_medications', 'medicines', 'drugs']],
            'notes' => ['Notes', false, '', '', ['comments', 'remarks']],
        ];
    }

    public function settings(): array
    {
        $branches = Branch::on('tenant')->orderByDesc('is_main')->orderBy('name')->pluck('name', 'id')->all();
        return ['branch_id' => ['Branch for patients without one', $branches, array_key_first($branches)]];
    }

    public function check(array $in, DataImportRow $row, ImportContext $ctx): void
    {
        $v = $ctx->values;
        $first = Values::text($in['first_name'] ?? '', 80);
        $last = Values::text($in['last_name'] ?? '', 80);
        if (!$first || !$last) throw new RowError('First name and last name are required.');
        $dob = $v->date($in['date_of_birth'] ?? '', 'Date of birth');
        $notes = [];

        [$idType, $idNumber] = $this->id($in);
        $foreign = (bool) Values::bool($in['id_foreign'] ?? '', 'Foreign ID');
        if ($idNumber !== null) {
            $idNumber = PatientIdentity::normalise($idNumber);
            $err = PatientIdentity::formatError($idType, $idNumber, $foreign, $dob);
            if ($err) throw new RowError($err);
        }

        $country = Values::text($in['country'] ?? '', 100);
        foreach (['phone_primary' => 'Phone', 'phone_secondary' => 'Second phone'] as $f => $label) {
            if (\App\Support\PhoneNumber::normalize($in[$f] ?? '', $country) === false) {
                throw new RowError("{$label} \"" . trim((string) $in[$f]) . '" is not a phone number TTMed can read. Use 777-1234, 868-777-1234 or the full number with its country code.');
            }
        }

        $data = array_filter([
            'legacy_id' => Values::text($in['legacy_id'] ?? '', 191),
            'title' => Values::text($in['title'] ?? '', 20),
            'first_name' => $first, 'middle_name' => Values::text($in['middle_name'] ?? '', 80), 'last_name' => $last,
            'gender' => Values::choice($in['gender'] ?? '', 'Sex', ['M' => 'Male', 'F' => 'Female', 'O' => 'Other'],
                ['m' => 'M', 'male' => 'M', 'f' => 'F', 'female' => 'F', 'o' => 'O', 'other' => 'O', 'x' => 'O']),
            'date_of_birth' => $dob,
            'id_type' => $idNumber ? $idType : null, 'id_number' => $idNumber, 'id_foreign' => $idNumber ? $foreign : null,
            'phone_primary' => Values::text($in['phone_primary'] ?? '', 30), 'phone_secondary' => Values::text($in['phone_secondary'] ?? '', 30),
            'email' => Values::text($in['email'] ?? '', 150),
            'address' => Values::text($in['address'] ?? '', 500), 'city' => Values::text($in['city'] ?? '', 100),
            'country' => Values::text($in['country'] ?? '', 100),
            'occupation' => Values::text($in['occupation'] ?? '', 100), 'employer' => Values::text($in['employer'] ?? '', 150),
            'marital_status' => Values::choice($in['marital_status'] ?? '', 'Marital status',
                ['single' => 'Single', 'married' => 'Married', 'divorced' => 'Divorced', 'widowed' => 'Widowed', 'separated' => 'Separated', 'common_law' => 'Common law'],
                ['s' => 'single', 'm' => 'married', 'd' => 'divorced', 'w' => 'widowed', 'widow' => 'widowed', 'widower' => 'widowed', 'commonlaw' => 'common_law', 'partner' => 'common_law']),
            'insurance_policy_number' => Values::text($in['insurance_policy_number'] ?? '', 100),
            'insurance_group_number' => Values::text($in['insurance_group_number'] ?? '', 100),
            'notes' => Values::longText($in['notes'] ?? '', 2000),
        ], fn ($x) => $x !== null);

        if (isset($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) throw new RowError("Email '{$data['email']}' is not a valid address.");
        $blood = strtoupper(str_replace(' ', '', (string) ($in['blood_type'] ?? '')));
        if ($blood !== '') {
            $blood = str_replace(['POS', 'NEG', 'POSITIVE', 'NEGATIVE'], ['+', '-', '+', '-'], $blood);
            if (!in_array($blood, ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], true)) throw new RowError("Blood type '{$in['blood_type']}' is not recognised.");
            $data['blood_type'] = $blood;
        }
        if ($name = Values::text($in['insurance_provider'] ?? '')) {
            $ins = InsuranceProvider::on('tenant')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->orWhereRaw('LOWER(code) = ?', [mb_strtolower($name)])->first();
            if ($ins) $data['insurance_provider_id'] = $ins->id;
            else $notes[] = "Insurance company '{$name}' is not set up in TTMed, so it was left blank.";
        }
        if ($name = Values::text($in['branch'] ?? '')) {
            $b = Branch::on('tenant')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first() ?? throw new RowError("Branch '{$name}' does not exist.");
            $data['branch_id'] = $b->id;
        }
        foreach (self::LISTS as $col => [, , $max]) {
            $items = array_values(array_unique(array_filter(array_map(fn ($s) => Values::text($s, $max), preg_split('/[;|]/', (string) ($in[$col] ?? ''))))));
            if ($items) $data[$col] = $items;
        }
        if (!$idNumber && PatientIdentity::required($dob)) $notes[] = 'No ID number.';
        $note = $notes ? implode(' ', $notes) : null;

        // Duplicates inside the file.
        $key = $idNumber ? PatientIdentity::key($idType, $idNumber, $foreign)
            : (isset($data['legacy_id']) ? 'L:' . mb_strtolower($data['legacy_id']) : 'N:' . Values::norm($first) . '|' . Values::norm($last) . '|' . $dob);
        $row->dedupe_key = $key;
        if ($line = $ctx->seenEarlier($row, $key)) {
            $this->duplicate($row, $data, "Same patient as row {$line} of this file.");
            return;
        }

        // Duplicates in TTMed.
        if ($idNumber && ($owner = app(PatientIdentity::class)->owner($idType, $idNumber, null, $foreign))) {
            if (Values::norm($owner->last_name) === Values::norm($last) || Values::norm($owner->first_name) === Values::norm($first)) {
                $this->duplicate($row, $data, "Already in TTMed as {$owner->patient_number} ({$owner->display_name}): the ID number matches." . ($owner->trashed() ? ' That file is archived.' : ''), $owner->id);
                return;
            }
            $this->decide($row, $data, 'possible_match',
                "ID number already belongs to {$owner->display_name} ({$owner->patient_number}), but the names differ. Link to that patient or skip.",
                [$this->candidate($owner, ['Same ID number'])]);
            return;
        }
        if (isset($data['legacy_id']) && $ctx->source
            && ($link = ExternalPatientLink::on('tenant')->where('source_id', $ctx->source->id)->where('external_id', $data['legacy_id'])->first())
            && ($pt = Patient::withTrashed()->find($link->patient_id))) {
            $this->duplicate($row, $data, "Already in TTMed as {$pt->patient_number} ({$pt->display_name}): imported from {$ctx->source->name} before.", $pt->id);
            return;
        }
        $matches = app(PatientIdentity::class)->possibleMatches($data + ['id_type' => $idType]);
        if ($matches->isNotEmpty()) {
            $c = $matches->map(fn ($m) => $this->candidate($m['patient'], $m['reasons']))->values()->all();
            $why = count($c) === 1 ? "Looks like {$c[0]['name']} ({$c[0]['number']}): " . implode(', ', $c[0]['reasons']) . '.' : count($c) . ' TTMed patients look similar.';
            $this->decide($row, $data, 'possible_match', $why . ($note ? ' ' . $note : ''), $c);
            return;
        }
        $this->ready($row, $data, $note);
    }

    /** [type, number] from either id_type + id_number or separate ID columns. */
    private function id(array $in): array
    {
        $num = Values::text($in['id_number'] ?? '', 50);
        $type = Values::choice($in['id_type'] ?? '', 'ID type', PatientIdentity::TYPES, [
            'nid' => 'national_id', 'national' => 'national_id', 'id' => 'national_id', 'id_card' => 'national_id', 'national_id_card' => 'national_id',
            'dp' => 'drivers_permit', 'permit' => 'drivers_permit', 'driver_s_permit' => 'drivers_permit', 'drivers_license' => 'drivers_permit',
            'drivers_licence' => 'drivers_permit', 'driving_permit' => 'drivers_permit', 'pp' => 'passport',
        ]);
        if ($num !== null) {
            if (!$type) {
                if (preg_match('/^\d{11}$/', PatientIdentity::normalise($num))) $type = 'national_id';
                else throw new RowError("Add the ID type for ID number {$num} (national_id, drivers_permit or passport).");
            }
            return [$type, $num];
        }
        foreach (['national_id' => 'national_id', 'drivers_permit' => 'drivers_permit', 'passport_number' => 'passport'] as $col => $t) {
            if ($n = Values::text($in[$col] ?? '', 50)) return [$t, $n];
        }
        return [null, null];
    }

    private function candidate(Patient $p, array $reasons): array
    {
        return ['id' => $p->id, 'number' => $p->patient_number, 'name' => $p->display_name,
            'dob' => $p->date_of_birth?->format('d M Y'), 'id_label' => $p->id_number ? $p->id_label . ' ' . $p->id_number : null,
            'phone' => $p->phone_primary, 'reasons' => array_values($reasons), 'archived' => $p->trashed()];
    }

    public function decisions(DataImportRow $row): array
    {
        $idTaken = collect($row->candidates ?? [])->contains(fn ($c) => in_array('Same ID number', $c['reasons'] ?? [], true));
        return $idTaken ? ['link' => 'Same person: link', 'skip' => 'Skip'] : ['link' => 'Same person: link', 'create' => 'Different person: import as new', 'skip' => 'Skip'];
    }

    public function commit(DataImportRow $row, ImportContext $ctx): void
    {
        $d = $row->data ?? [];
        if ($row->status === 'duplicate') {
            // Remember which TTMed patient the old ID belongs to, so history files find them.
            if ($row->target_id && !empty($d['legacy_id']) && $ctx->source) $this->link($ctx, $d['legacy_id'], $row->target_id, 'auto', $ctx->user->id);
            return;
        }
        if ($row->status === 'decide' && $row->decision === 'link') {
            $pt = Patient::withTrashed()->find($row->target_id) ?? throw new RowError('The patient chosen to link to no longer exists.');
            if (!empty($d['legacy_id']) && $ctx->source) $this->link($ctx, $d['legacy_id'], $pt->id, 'manual', $ctx->user->id);
            $row->patient_id = $pt->id;
            $this->done($row, 'linked', "Linked to {$pt->patient_number} ({$pt->display_name}). Their details were not changed.");
            return;
        }

        // Final duplicate guard: something may have changed since the rows were checked.
        if (!empty($d['id_number']) && ($owner = app(PatientIdentity::class)->owner($d['id_type'], $d['id_number'], null, (bool) ($d['id_foreign'] ?? false)))) {
            $this->done($row, 'duplicate', "Already in TTMed as {$owner->patient_number}: the ID number matches.", $owner->id);
            return;
        }
        if (!empty($d['legacy_id']) && $ctx->source && ExternalPatientLink::on('tenant')->where('source_id', $ctx->source->id)->where('external_id', $d['legacy_id'])->exists()) {
            $this->done($row, 'duplicate', 'Already imported from ' . $ctx->source->name . '.');
            return;
        }

        $fields = collect($d)->except(['legacy_id', 'allergies', 'conditions', 'medications'])->all();
        $pt = Patient::on('tenant')->create($fields + [
            'patient_number' => app(PatientNumberService::class)->generate(),
            'branch_id' => $d['branch_id'] ?? ($ctx->option('branch_id') ?: Branch::on('tenant')->orderByDesc('is_main')->value('id')),
            'registered_by' => $ctx->user->id,
            'is_active' => true,
            'id_foreign' => (bool) ($d['id_foreign'] ?? false),
        ]);
        if (!empty($d['legacy_id']) && $ctx->source) $this->link($ctx, $d['legacy_id'], $pt->id, 'created', $ctx->user->id);

        $now = now();
        $added = [];
        foreach (self::LISTS as $col => [$table, $field]) {
            foreach ($d[$col] ?? [] as $item) {
                $extra = match ($table) {
                    'patient_allergies' => ['is_active' => true],
                    'patient_conditions' => ['status' => 'active'],
                    default => ['is_current' => true, 'notes' => 'Imported from ' . ($ctx->source->name ?? 'previous system')],
                };
                DB::connection('tenant')->table($table)->insert([$field => $item, 'patient_id' => $pt->id, 'recorded_by' => $ctx->user->id,
                    'external_source_id' => $ctx->source?->id, 'external_ref' => 'import:' . $ctx->import->id . ':' . $row->line,
                    'created_at' => $now, 'updated_at' => $now] + $extra);
            }
            if (!empty($d[$col])) $added[] = count($d[$col]) . ' ' . (count($d[$col]) === 1 ? ['allergies' => 'allergy', 'conditions' => 'condition', 'medications' => 'medicine'][$col] : ($col === 'medications' ? 'medicines' : $col));
        }
        app(AuditService::class)->logTenant('patient.imported', 'patient', $pt->id, null,
            ['import_id' => $ctx->import->id, 'line' => $row->line, 'patient_number' => $pt->patient_number]);
        $row->patient_id = $pt->id;
        $this->done($row, 'imported', "Created {$pt->patient_number}" . ($added ? ' with ' . implode(', ', $added) : '') . '.', $pt->id);
    }

    private function link(ImportContext $ctx, string $legacyId, int $patientId, string $method, int $userId): void
    {
        ExternalPatientLink::on('tenant')->firstOrCreate(
            ['source_id' => $ctx->source->id, 'external_id' => $legacyId],
            ['patient_id' => $patientId, 'linked_by' => $userId, 'method' => $method],
        );
    }

    public function summary(DataImportRow $row): string
    {
        $d = $row->data ?: [];
        $r = $row->raw ?? [];
        $name = trim(($d['first_name'] ?? '') . ' ' . ($d['last_name'] ?? ''));
        if ($name === '') return implode(' · ', array_slice(array_filter($r, fn ($x) => $x !== ''), 0, 3));
        return $name . (isset($d['date_of_birth']) ? ' · born ' . \Carbon\Carbon::parse($d['date_of_birth'])->format('d M Y') : '')
            . (isset($d['id_number']) ? ' · ' . PatientIdentity::label($d['id_type']) . ' ' . $d['id_number'] : '');
    }
}
