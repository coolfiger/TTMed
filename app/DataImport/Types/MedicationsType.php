<?php

namespace App\DataImport\Types;

use App\DataImport\ImportContext;
use App\DataImport\RowError;
use App\DataImport\Values;
use App\Models\Tenant\DataImportRow;
use Illuminate\Support\Facades\DB;

class MedicationsType extends PatientHistoryType
{
    public function key(): string { return 'medications'; }
    public function label(): string { return 'Medicines'; }
    public function description(): string { return 'Current and past medicines, with dose and how often.'; }
    protected function noun(int $n): string { return $n === 1 ? 'medicine' : 'medicines'; }

    protected function itemColumns(): array
    {
        return [
            'medication_name' => ['Medicine', true, '', 'Metformin', ['medication', 'medicine', 'drug', 'drug_name']],
            'dosage' => ['Dose', false, '', '500mg', ['dose', 'strength']],
            'frequency' => ['How often', false, '', 'Twice daily', ['freq', 'directions', 'sig']],
            'route' => ['Route', false, '', 'Oral', []],
            'start_date' => ['Start date', false, '', '2021-02-10', ['started', 'date_started', 'date']],
            'end_date' => ['End date', false, 'Blank if still taking it', '', ['stopped', 'date_stopped']],
            'current' => ['Still taking', false, 'yes or no (blank: yes unless there is an end date in the past)', 'yes', ['is_current', 'active', 'status']],
            'prescribed_by' => ['Prescribed by', false, '', 'Dr. K. Mohammed', ['prescriber', 'doctor']],
            'notes' => ['Notes', false, '', '', ['comments']],
        ];
    }

    protected function clean(array $in, ImportContext $ctx): array
    {
        $name = Values::text($in['medication_name'] ?? '', 150) ?? throw new RowError('Medicine is required.');
        $start = $ctx->values->date($in['start_date'] ?? '', 'Start date');
        $end = $ctx->values->date($in['end_date'] ?? '', 'End date', true);
        if ($start && $end && $end < $start) throw new RowError('End date is before the start date.');
        $current = Values::bool($in['current'] ?? '', 'Still taking') ?? !($end && $end < today()->toDateString());
        return [
            'medication_name' => $name, 'dosage' => Values::text($in['dosage'] ?? '', 100), 'frequency' => Values::text($in['frequency'] ?? '', 100),
            'route' => Values::text($in['route'] ?? '', 50), 'start_date' => $start, 'end_date' => $end, 'is_current' => $current,
            'prescribed_by' => Values::text($in['prescribed_by'] ?? '', 150), 'notes' => Values::longText($in['notes'] ?? '', 1000),
        ];
    }

    protected function signature(array $d): string
    {
        return Values::norm($d['medication_name']) . '|' . Values::norm($d['dosage']) . '|' . ($d['start_date'] ?? '') . '|' . ($d['is_current'] ? 1 : 0);
    }

    /** Same medicine and dose: if both are current it is the same prescription; past courses also need the same start date. */
    protected function findSame(int $patientId, array $d): ?int
    {
        $name = Values::norm($d['medication_name']);
        $dose = Values::norm($d['dosage']);
        $id = DB::connection('tenant')->table('patient_medications')->where('patient_id', $patientId)->get(['id', 'medication_name', 'dosage', 'start_date', 'is_current'])
            ->first(function ($r) use ($d, $name, $dose) {
                if (Values::norm($r->medication_name) !== $name) return false;
                if ($dose !== '' && Values::norm($r->dosage) !== '' && Values::norm($r->dosage) !== $dose) return false;
                if ($d['is_current'] && $r->is_current) return true;
                return $d['start_date'] && $r->start_date && substr((string) $r->start_date, 0, 10) === $d['start_date'];
            })?->id;
        return $id ? (int) $id : null;
    }

    protected function existingCount(int $patientId): int
    {
        return DB::connection('tenant')->table('patient_medications')->where('patient_id', $patientId)->count();
    }

    protected function insert(int $patientId, array $d, DataImportRow $row, ImportContext $ctx): int
    {
        return $this->insertRow('patient_medications', $this->strip($d) + $this->ref($row, $ctx) + ['patient_id' => $patientId, 'recorded_by' => $ctx->user->id]);
    }

    protected function itemLabel(array $d): string
    {
        return trim($d['medication_name'] . ' ' . ($d['dosage'] ?? '') . ' ' . ($d['frequency'] ?? '')) . ($d['is_current'] ? ' · current' : ' · past');
    }
}
