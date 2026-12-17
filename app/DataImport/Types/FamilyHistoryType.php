<?php

namespace App\DataImport\Types;

use App\DataImport\ImportContext;
use App\DataImport\RowError;
use App\DataImport\Values;
use App\Models\Tenant\DataImportRow;
use App\Models\Tenant\PatientFamilyHistory;
use Illuminate\Support\Facades\DB;

class FamilyHistoryType extends PatientHistoryType
{
    public function key(): string { return 'family_history'; }
    public function label(): string { return 'Family history'; }
    public function description(): string { return 'Conditions in the patient\'s family: who, and what.'; }
    protected function noun(int $n): string { return $n === 1 ? 'family history entry' : 'family history entries'; }

    protected function itemColumns(): array
    {
        return [
            'relationship' => ['Relative', true, implode(', ', array_keys(PatientFamilyHistory::RELATIONSHIPS)) . ' (brother, sister, mom, dad also accepted)', 'mother', ['relative', 'relation', 'family_member']],
            'condition' => ['Condition', true, '', 'Breast cancer', ['condition_name', 'diagnosis', 'illness']],
            'notes' => ['Notes', false, '', 'Diagnosed at 52', ['comments']],
        ];
    }

    protected function clean(array $in, ImportContext $ctx): array
    {
        return [
            'relationship' => Values::choice($in['relationship'] ?? '', 'Relative', PatientFamilyHistory::RELATIONSHIPS, [
                'mom' => 'mother', 'mum' => 'mother', 'dad' => 'father', 'brother' => 'sibling', 'sister' => 'sibling', 'siblings' => 'sibling',
                'grandmother' => 'other', 'grandfather' => 'other', 'aunt' => 'other', 'uncle' => 'other', 'cousin' => 'other',
                'son' => 'other', 'daughter' => 'other', 'child' => 'other',
            ]) ?? throw new RowError('Relative is required.'),
            'condition' => Values::text($in['condition'] ?? '', 200) ?? throw new RowError('Condition is required.'),
            'notes' => Values::text($in['notes'] ?? '', 500),
        ];
    }

    protected function signature(array $d): string { return $d['relationship'] . '|' . Values::norm($d['condition']); }

    protected function findSame(int $patientId, array $d): ?int
    {
        $c = Values::norm($d['condition']);
        $id = DB::connection('tenant')->table('patient_family_histories')->where('patient_id', $patientId)->where('relationship', $d['relationship'])
            ->get(['id', 'condition'])->first(fn ($r) => Values::norm($r->condition) === $c)?->id;
        return $id ? (int) $id : null;
    }

    protected function existingCount(int $patientId): int
    {
        return DB::connection('tenant')->table('patient_family_histories')->where('patient_id', $patientId)->count();
    }

    protected function insert(int $patientId, array $d, DataImportRow $row, ImportContext $ctx): int
    {
        return $this->insertRow('patient_family_histories', $this->strip($d) + ['patient_id' => $patientId, 'recorded_by' => $ctx->user->id]);
    }

    protected function itemLabel(array $d): string
    {
        return (PatientFamilyHistory::RELATIONSHIPS[$d['relationship']] ?? $d['relationship']) . ': ' . $d['condition'];
    }
}
