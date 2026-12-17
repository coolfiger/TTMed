<?php

namespace App\DataImport\Types;

use App\DataImport\ImportContext;
use App\DataImport\RowError;
use App\DataImport\Values;
use App\Models\Tenant\DataImportRow;
use Illuminate\Support\Facades\DB;

class AllergiesType extends PatientHistoryType
{
    public function key(): string { return 'allergies'; }
    public function label(): string { return 'Allergies'; }
    public function description(): string { return 'Known allergies, with reaction and severity.'; }
    protected function noun(int $n): string { return $n === 1 ? 'allergy' : 'allergies'; }

    protected function itemColumns(): array
    {
        return [
            'allergen' => ['Allergen', true, 'What they are allergic to', 'Penicillin', ['allergy', 'substance', 'agent']],
            'reaction' => ['Reaction', false, '', 'Rash, swelling', ['reactions', 'symptoms']],
            'severity' => ['Severity', false, 'mild, moderate, severe or life_threatening', 'severe', []],
            'active' => ['Still active', false, 'yes or no (blank = yes)', 'yes', ['status', 'is_active', 'current']],
        ];
    }

    protected function clean(array $in, ImportContext $ctx): array
    {
        $a = Values::text($in['allergen'] ?? '', 150) ?? throw new RowError('Allergen is required.');
        return [
            'allergen' => $a,
            'reaction' => Values::text($in['reaction'] ?? '', 200),
            'severity' => Values::choice($in['severity'] ?? '', 'Severity',
                ['mild' => 'Mild', 'moderate' => 'Moderate', 'severe' => 'Severe', 'life_threatening' => 'Life-threatening'],
                ['anaphylaxis' => 'life_threatening', 'anaphylactic' => 'life_threatening', 'critical' => 'life_threatening', 'low' => 'mild', 'medium' => 'moderate', 'high' => 'severe']),
            'is_active' => Values::bool($in['active'] ?? '', 'Still active') ?? true,
        ];
    }

    protected function signature(array $d): string { return Values::norm($d['allergen']); }

    protected function findSame(int $patientId, array $d): ?int
    {
        $sig = $this->signature($d);
        $id = DB::connection('tenant')->table('patient_allergies')->where('patient_id', $patientId)->get(['id', 'allergen'])
            ->first(fn ($r) => Values::norm($r->allergen) === $sig)?->id;
        return $id ? (int) $id : null;
    }

    protected function existingCount(int $patientId): int
    {
        return DB::connection('tenant')->table('patient_allergies')->where('patient_id', $patientId)->count();
    }

    protected function insert(int $patientId, array $d, DataImportRow $row, ImportContext $ctx): int
    {
        return $this->insertRow('patient_allergies', $this->strip($d) + $this->ref($row, $ctx) + ['patient_id' => $patientId, 'recorded_by' => $ctx->user->id]);
    }

    protected function itemLabel(array $d): string
    {
        return $d['allergen'] . (!empty($d['severity']) ? " ({$d['severity']})" : '') . (!empty($d['reaction']) ? " · {$d['reaction']}" : '');
    }
}
