<?php

namespace App\DataImport\Types;

use App\Clinical\Icd10Catalogue;
use App\DataImport\ImportContext;
use App\DataImport\RowError;
use App\DataImport\Values;
use App\Models\Tenant\DataImportRow;
use Illuminate\Support\Facades\DB;

class ConditionsType extends PatientHistoryType
{
    public function key(): string { return 'conditions'; }
    public function label(): string { return 'Medical conditions'; }
    public function description(): string { return 'Diagnoses and long-term conditions, with ICD-10 codes where you have them.'; }
    protected function noun(int $n): string { return $n === 1 ? 'condition' : 'conditions'; }

    protected function itemColumns(): array
    {
        return [
            'condition_name' => ['Condition', false, 'Required unless an ICD-10 code is given', 'Type 2 diabetes', ['condition', 'diagnosis', 'problem', 'description']],
            'icd10_code' => ['ICD-10 code', false, 'Checked against the ICD-10 list', 'E11.9', ['icd10', 'icd_10', 'icd', 'code', 'diagnosis_code']],
            'diagnosed_date' => ['Date diagnosed', false, '', '2019-06-01', ['date', 'onset', 'onset_date', 'date_diagnosed']],
            'status' => ['Status', false, 'active, chronic, in_remission or resolved (blank = active)', 'chronic', []],
            'notes' => ['Notes', false, '', '', ['comments']],
        ];
    }

    protected function clean(array $in, ImportContext $ctx): array
    {
        $name = Values::text($in['condition_name'] ?? '', 200);
        $code = Values::text($in['icd10_code'] ?? '', 20);
        if ($code) {
            $hit = Icd10Catalogue::find($code) ?? throw new RowError("ICD-10 code {$code} is not in the ICD-10 list.");
            $code = $hit->code;
            $name ??= mb_substr($hit->description, 0, 200);
        }
        if (!$name) throw new RowError('Condition or ICD-10 code is required.');
        return [
            'condition_name' => $name, 'icd10_code' => $code,
            'diagnosed_date' => $ctx->values->date($in['diagnosed_date'] ?? '', 'Date diagnosed'),
            'status' => Values::choice($in['status'] ?? '', 'Status', ['active' => 'Active', 'chronic' => 'Chronic', 'in_remission' => 'In remission', 'resolved' => 'Resolved'],
                ['remission' => 'in_remission', 'inactive' => 'resolved', 'cured' => 'resolved', 'past' => 'resolved', 'current' => 'active']) ?? 'active',
            'notes' => Values::longText($in['notes'] ?? '', 2000),
        ];
    }

    protected function signature(array $d): string { return $d['icd10_code'] ? 'C:' . strtoupper($d['icd10_code']) : Values::norm($d['condition_name']); }

    protected function findSame(int $patientId, array $d): ?int
    {
        $name = Values::norm($d['condition_name']);
        $id = DB::connection('tenant')->table('patient_conditions')->where('patient_id', $patientId)->get(['id', 'condition_name', 'icd10_code'])
            ->first(fn ($r) => Values::norm($r->condition_name) === $name || ($d['icd10_code'] && strtoupper((string) $r->icd10_code) === strtoupper($d['icd10_code'])))?->id;
        return $id ? (int) $id : null;
    }

    protected function existingCount(int $patientId): int
    {
        return DB::connection('tenant')->table('patient_conditions')->where('patient_id', $patientId)->count();
    }

    protected function insert(int $patientId, array $d, DataImportRow $row, ImportContext $ctx): int
    {
        return $this->insertRow('patient_conditions', $this->strip($d) + $this->ref($row, $ctx) + ['patient_id' => $patientId, 'recorded_by' => $ctx->user->id]);
    }

    protected function itemLabel(array $d): string
    {
        return $d['condition_name'] . ($d['icd10_code'] ? " [{$d['icd10_code']}]" : '') . " · {$d['status']}";
    }
}
