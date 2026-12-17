<?php

namespace App\DataImport\Types;

use App\DataImport\ImportContext;
use App\DataImport\RowError;
use App\DataImport\Values;
use App\Models\Tenant\DataImportRow;
use App\Models\Tenant\ExternalHistoryEntry;

class LabResultsType extends PatientHistoryType
{
    public function key(): string { return 'lab_results'; }
    public function label(): string { return 'Past lab results'; }
    public function description(): string { return 'Results from the old system, one test per row. Shown read-only under External Records.'; }
    protected function noun(int $n): string { return $n === 1 ? 'imported lab result' : 'imported lab results'; }

    public function settings(): array
    {
        return ['existing_history' => ['When a patient already has imported lab results', [
            'append' => 'Add the new ones', 'ask' => 'Ask me for each patient', 'skip' => "Skip that patient's rows",
        ], 'append']];
    }

    protected function itemColumns(): array
    {
        return [
            'test_name' => ['Test', true, '', 'HbA1c', ['test', 'investigation', 'analyte']],
            'result_date' => ['Date', true, '', '2024-01-15', ['date', 'collected', 'collection_date', 'reported']],
            'result' => ['Result', true, '', '7.2', ['value', 'result_value']],
            'units' => ['Units', false, '', '%', ['unit']],
            'reference_range' => ['Normal range', false, '', '4.0–5.6', ['range', 'ref_range', 'normal_range']],
            'flag' => ['Flag', false, 'H, L, abnormal…', 'H', ['abnormal']],
            'laboratory' => ['Laboratory', false, '', 'Medical Associates Lab', ['lab', 'facility']],
        ];
    }

    protected function clean(array $in, ImportContext $ctx): array
    {
        return [
            'test_name' => Values::text($in['test_name'] ?? '', 150) ?? throw new RowError('Test is required.'),
            'result_date' => $ctx->values->date($in['result_date'] ?? '', 'Date') ?? throw new RowError('Date is required.'),
            'result' => Values::text($in['result'] ?? '', 200) ?? throw new RowError('Result is required.'),
            'units' => Values::text($in['units'] ?? '', 40), 'reference_range' => Values::text($in['reference_range'] ?? '', 80),
            'flag' => Values::text($in['flag'] ?? '', 20), 'laboratory' => Values::text($in['laboratory'] ?? '', 255),
        ];
    }

    private function title(array $d): string
    {
        return $d['test_name'] . ': ' . $d['result'] . ($d['units'] ? " {$d['units']}" : '') . ($d['flag'] ? " ({$d['flag']})" : '');
    }

    protected function signature(array $d): string { return $d['result_date'] . '|' . Values::norm($d['test_name']); }

    protected function findSame(int $patientId, array $d): ?int
    {
        return $this->sameExternal($patientId, 'observation', $d['result_date'], $this->title($d));
    }

    protected function existingCount(int $patientId): int
    {
        return ExternalHistoryEntry::on('tenant')->where('patient_id', $patientId)->where('resource_type', 'observation')->count();
    }

    protected function insert(int $patientId, array $d, DataImportRow $row, ImportContext $ctx): int
    {
        return $this->external($patientId, 'observation', $d['result_date'], $this->title($d),
            $d['reference_range'] ? "Normal range: {$d['reference_range']}" : null, null, $d['laboratory'], $ctx);
    }

    protected function itemLabel(array $d): string
    {
        return \Carbon\Carbon::parse($d['result_date'])->format('d M Y') . ' · ' . $this->title($d);
    }
}
