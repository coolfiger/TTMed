<?php

namespace App\DataImport\Types;

use App\DataImport\ImportContext;
use App\DataImport\RowError;
use App\DataImport\Values;
use App\Models\Tenant\DataImportRow;
use App\Models\Tenant\ExternalHistoryEntry;

class ImmunisationsType extends PatientHistoryType
{
    public function key(): string { return 'immunisations'; }
    public function label(): string { return 'Vaccines given'; }
    public function description(): string { return 'Vaccines recorded in the old system. Shown read-only under External Records.'; }
    protected function noun(int $n): string { return $n === 1 ? 'imported vaccine' : 'imported vaccines'; }

    public function settings(): array
    {
        return ['existing_history' => ['When a patient already has imported vaccines', [
            'append' => 'Add the new ones', 'ask' => 'Ask me for each patient', 'skip' => "Skip that patient's rows",
        ], 'append']];
    }

    protected function itemColumns(): array
    {
        return [
            'vaccine' => ['Vaccine', true, '', 'MMR', ['vaccine_name', 'immunization', 'immunisation', 'vaccination']],
            'date_given' => ['Date given', true, '', '2019-04-12', ['date', 'administered_on', 'given_on']],
            'dose' => ['Dose', false, 'Dose number or label', '2', ['dose_number']],
            'lot_number' => ['Lot number', false, '', '', ['lot', 'batch']],
            'given_by' => ['Given by', false, '', '', ['administered_by', 'nurse', 'performer']],
            'facility' => ['Facility', false, '', '', ['clinic', 'location']],
            'notes' => ['Notes', false, '', '', ['comments']],
        ];
    }

    protected function clean(array $in, ImportContext $ctx): array
    {
        return [
            'vaccine' => Values::text($in['vaccine'] ?? '', 200) ?? throw new RowError('Vaccine is required.'),
            'date_given' => $ctx->values->date($in['date_given'] ?? '', 'Date given') ?? throw new RowError('Date given is required.'),
            'dose' => Values::text($in['dose'] ?? '', 40), 'lot_number' => Values::text($in['lot_number'] ?? '', 60),
            'given_by' => Values::text($in['given_by'] ?? '', 255), 'facility' => Values::text($in['facility'] ?? '', 255),
            'notes' => Values::text($in['notes'] ?? '', 1000),
        ];
    }

    private function title(array $d): string
    {
        return $d['vaccine'] . ($d['dose'] ? (ctype_digit($d['dose']) ? " dose {$d['dose']}" : " ({$d['dose']})") : '');
    }

    protected function signature(array $d): string { return $d['date_given'] . '|' . Values::norm($d['vaccine']); }

    protected function findSame(int $patientId, array $d): ?int
    {
        return $this->sameExternal($patientId, 'immunization', $d['date_given'], $this->title($d));
    }

    protected function existingCount(int $patientId): int
    {
        return ExternalHistoryEntry::on('tenant')->where('patient_id', $patientId)->where('resource_type', 'immunization')->count();
    }

    protected function insert(int $patientId, array $d, DataImportRow $row, ImportContext $ctx): int
    {
        $detail = trim(implode("\n", array_filter([$d['lot_number'] ? "Lot {$d['lot_number']}" : null, $d['notes']]))) ?: null;
        return $this->external($patientId, 'immunization', $d['date_given'], $this->title($d), $detail, $d['given_by'], $d['facility'], $ctx);
    }

    protected function itemLabel(array $d): string
    {
        return \Carbon\Carbon::parse($d['date_given'])->format('d M Y') . ' · ' . $this->title($d);
    }
}
