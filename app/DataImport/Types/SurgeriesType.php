<?php

namespace App\DataImport\Types;

use App\DataImport\ImportContext;
use App\DataImport\RowError;
use App\DataImport\Values;
use App\Models\Tenant\DataImportRow;
use Illuminate\Support\Facades\DB;

class SurgeriesType extends PatientHistoryType
{
    public function key(): string { return 'surgeries'; }
    public function label(): string { return 'Past surgeries'; }
    public function description(): string { return 'Operations the patient has had, with year and hospital.'; }
    protected function noun(int $n): string { return $n === 1 ? 'surgery' : 'surgeries'; }

    protected function itemColumns(): array
    {
        return [
            'procedure_name' => ['Operation', true, '', 'Appendectomy', ['procedure', 'surgery', 'operation']],
            'surgery_year' => ['Year', false, 'Year, or a full date', '2015', ['year', 'date', 'surgery_date']],
            'hospital' => ['Hospital', false, '', 'Port of Spain General', ['facility', 'where']],
            'notes' => ['Notes', false, '', '', ['comments']],
        ];
    }

    protected function clean(array $in, ImportContext $ctx): array
    {
        $name = Values::text($in['procedure_name'] ?? '', 200) ?? throw new RowError('Operation is required.');
        $y = trim((string) ($in['surgery_year'] ?? ''));
        $year = null;
        if ($y !== '') {
            $year = preg_match('/^\d{4}$/', $y) ? (int) $y : (int) substr((string) $ctx->values->date($y, 'Year'), 0, 4);
            if ($year < 1900 || $year > (int) date('Y')) throw new RowError("Year {$y} looks wrong.");
        }
        return ['procedure_name' => $name, 'surgery_year' => $year, 'hospital' => Values::text($in['hospital'] ?? '', 200), 'notes' => Values::longText($in['notes'] ?? '', 1000)];
    }

    protected function signature(array $d): string { return Values::norm($d['procedure_name']) . '|' . ($d['surgery_year'] ?? ''); }

    protected function findSame(int $patientId, array $d): ?int
    {
        $name = Values::norm($d['procedure_name']);
        $id = DB::connection('tenant')->table('patient_surgeries')->where('patient_id', $patientId)->whereNull('deleted_at')->get(['id', 'procedure_name', 'surgery_year'])
            ->first(fn ($r) => Values::norm($r->procedure_name) === $name && (!$r->surgery_year || !$d['surgery_year'] || (int) $r->surgery_year === $d['surgery_year']))?->id;
        return $id ? (int) $id : null;
    }

    protected function existingCount(int $patientId): int
    {
        return DB::connection('tenant')->table('patient_surgeries')->where('patient_id', $patientId)->whereNull('deleted_at')->count();
    }

    protected function insert(int $patientId, array $d, DataImportRow $row, ImportContext $ctx): int
    {
        $d = $this->strip($d);
        $d['notes'] = trim(($d['notes'] ?? '') . ' (Imported from ' . ($ctx->source->name ?? 'previous system') . ')');
        return $this->insertRow('patient_surgeries', $d + ['patient_id' => $patientId, 'recorded_by' => $ctx->user->id]);
    }

    protected function itemLabel(array $d): string
    {
        return $d['procedure_name'] . ($d['surgery_year'] ? " ({$d['surgery_year']})" : '') . ($d['hospital'] ? " · {$d['hospital']}" : '');
    }
}
