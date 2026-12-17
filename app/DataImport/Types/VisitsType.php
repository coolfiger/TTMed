<?php

namespace App\DataImport\Types;

use App\DataImport\ImportContext;
use App\DataImport\RowError;
use App\DataImport\Values;
use App\Models\Tenant\DataImportRow;
use App\Models\Tenant\ExternalHistoryEntry;

/** Past visits become read-only external history: they are never turned into TTMed consultations or signed notes. */
class VisitsType extends PatientHistoryType
{
    public function key(): string { return 'visits'; }
    public function label(): string { return 'Past visits'; }
    public function description(): string { return 'Consultations from the old system: date, reason, diagnosis and notes. Shown read-only under External Records.'; }
    protected function noun(int $n): string { return $n === 1 ? 'past visit' : 'past visits'; }

    public function settings(): array
    {
        return ['existing_history' => ['When a patient already has imported visits', [
            'append' => 'Add the new ones', 'ask' => 'Ask me for each patient', 'skip' => "Skip that patient's rows",
        ], 'append']];
    }

    protected function itemColumns(): array
    {
        return [
            'visit_date' => ['Visit date', true, 'Date, or date and time', '2022-11-08', ['date', 'encounter_date', 'consultation_date', 'seen_on']],
            'reason' => ['Reason for visit', true, 'Short title shown in the list', 'Follow-up: blood pressure', ['complaint', 'chief_complaint', 'title', 'visit_type', 'presenting_complaint']],
            'diagnosis' => ['Diagnosis', false, '', 'Essential hypertension (I10)', ['assessment', 'impression']],
            'notes' => ['Notes', false, 'The consultation note. Line breaks are kept.', 'BP 142/90. Continue amlodipine.', ['note', 'clinical_notes', 'details', 'plan', 'summary']],
            'doctor' => ['Doctor', false, '', 'Dr. K. Mohammed', ['seen_by', 'provider', 'physician', 'clinician']],
            'facility' => ['Facility', false, 'Blank: the previous system\'s name', '', ['clinic', 'location', 'branch']],
        ];
    }

    protected function clean(array $in, ImportContext $ctx): array
    {
        return [
            'visit_date' => $ctx->values->dateTime($in['visit_date'] ?? '', 'Visit date') ?? throw new RowError('Visit date is required.'),
            'reason' => Values::text($in['reason'] ?? '', 255) ?? throw new RowError('Reason for visit is required.'),
            'diagnosis' => Values::text($in['diagnosis'] ?? '', 500),
            'notes' => Values::longText($in['notes'] ?? '', 20000),
            'doctor' => Values::text($in['doctor'] ?? '', 255), 'facility' => Values::text($in['facility'] ?? '', 255),
        ];
    }

    protected function signature(array $d): string { return substr($d['visit_date'], 0, 10) . '|' . Values::norm($d['reason']); }

    protected function findSame(int $patientId, array $d): ?int
    {
        return $this->sameExternal($patientId, 'encounter', $d['visit_date'], $d['reason']);
    }

    protected function existingCount(int $patientId): int
    {
        return ExternalHistoryEntry::on('tenant')->where('patient_id', $patientId)->where('resource_type', 'encounter')->count();
    }

    protected function insert(int $patientId, array $d, DataImportRow $row, ImportContext $ctx): int
    {
        $detail = trim(($d['diagnosis'] ? "Diagnosis: {$d['diagnosis']}\n\n" : '') . ($d['notes'] ?? '')) ?: null;
        return $this->external($patientId, 'encounter', $d['visit_date'], $d['reason'], $detail, $d['doctor'], $d['facility'], $ctx);
    }

    protected function itemLabel(array $d): string
    {
        return \Carbon\Carbon::parse($d['visit_date'])->format('d M Y') . ' · ' . $d['reason'] . ($d['diagnosis'] ? " · {$d['diagnosis']}" : '');
    }
}
