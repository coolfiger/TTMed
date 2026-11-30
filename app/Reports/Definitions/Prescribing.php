<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;

class Prescribing extends Report
{
    public function key(): string { return 'prescribing'; }
    public function title(): string { return 'Prescribing'; }
    public function category(): string { return self::CLINICAL; }
    public function description(): string { return 'Most-prescribed medicines, prescriptions issued and cancelled, and how often allergies were checked. Counts only.'; }
    public function usesDoctor(): bool { return true; }

    public function run(ReportFilters $f): array
    {
        $rx = fn () => $this->doctor($this->between($this->branch($this->db()->table('prescriptions'), $f, 'prescriptions.branch_id'), $f, 'prescriptions.created_at'), $f, 'prescriptions.doctor_id');
        $statuses = $rx()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
        $checked = $rx()->where('allergy_checked', true)->count();
        $total = (int) $statuses->sum();
        $rows = $rx()->join('prescription_items', 'prescription_items.prescription_id', '=', 'prescriptions.id')
            ->where('prescriptions.status', '!=', 'cancelled')
            ->selectRaw('prescription_items.medication_name AS med, MAX(prescription_items.strength) AS strength, COUNT(*) AS n, COUNT(DISTINCT prescriptions.patient_id) AS p')
            ->groupBy('prescription_items.medication_name')->orderByDesc('n')->limit(100)->get()
            ->map(fn ($r) => ['medication' => $r->med, 'strength' => $r->strength, 'times' => (int) $r->n, 'patients' => (int) $r->p])->all();
        $top = array_slice($rows, 0, 10);
        return [
            'cards' => [self::card('Prescriptions', $total), self::card('Issued', (int) ($statuses['issued'] ?? 0)), self::card('Cancelled', (int) ($statuses['cancelled'] ?? 0)),
                        self::card('Allergy check recorded', $total ? round($checked / $total * 100, 1) : 0, null, $total && $checked / $total < 0.9 ? 'warn' : 'normal', 'percent')],
            'columns' => ['medication' => ['label' => 'Medication'], 'strength' => ['label' => 'Strength'], 'times' => ['label' => 'Times prescribed', 'type' => 'int'], 'patients' => ['label' => 'Patients', 'type' => 'int']],
            'rows' => $rows,
            'chart' => $top ? ['type' => 'bar', 'horizontal' => true, 'labels' => array_column($top, 'medication'), 'series' => [['label' => 'Times prescribed', 'data' => array_column($top, 'times')]]] : null,
        ];
    }
}
