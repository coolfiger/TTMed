<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;

class VisitsSummary extends Report
{
    public function key(): string { return 'visits_summary'; }
    public function title(): string { return 'Patient visits'; }
    public function category(): string { return self::OPERATIONAL; }
    public function description(): string { return 'Visits per day, unique patients, first-time versus returning patients, and visit types.'; }
    public function usesDoctor(): bool { return true; }

    public function run(ReportFilters $f): array
    {
        $base = fn () => $this->doctor($this->onDates($this->branch($this->db()->table('encounters'), $f, 'branch_id'), $f, 'encounter_date'), $f, 'doctor_id')
            ->where('status', '!=', 'cancelled');
        $byDay = $base()->selectRaw($this->dateExpr('encounter_date') . ' AS d, COUNT(*) AS n, COUNT(DISTINCT patient_id) AS p')->groupBy('d')->orderBy('d')->get();
        $types = $base()->selectRaw('visit_type, COUNT(*) AS n')->groupBy('visit_type')->pluck('n', 'visit_type');
        $total = (int) $byDay->sum('n');
        $unique = (int) $base()->distinct()->count('patient_id');
        $firstVisits = (int) $base()->whereNotExists(fn ($q) => $q->from('encounters AS e2')->whereColumn('e2.patient_id', 'encounters.patient_id')->whereColumn('e2.encounter_date', '<', 'encounters.encounter_date'))->distinct()->count('patient_id');
        $days = max(1, $byDay->count());

        [$labels, $data] = self::dailySeries($f, $byDay->pluck('n', 'd')->map(fn ($v) => (int) $v)->all());
        return [
            'cards' => [self::card('Visits', $total), self::card('Unique patients', $unique), self::card('First-ever visits', $firstVisits, 'New to the centre'),
                        self::card('Average per working day', round($total / $days, 1), null, 'normal', 'decimal')],
            'columns' => ['date' => ['label' => 'Date', 'type' => 'date'], 'visits' => ['label' => 'Visits', 'type' => 'int'], 'patients' => ['label' => 'Unique patients', 'type' => 'int']],
            'rows' => $byDay->map(fn ($r) => ['date' => $r->d, 'visits' => (int) $r->n, 'patients' => (int) $r->p])->all(),
            'chart' => ['type' => 'bar', 'labels' => $labels, 'series' => [['label' => 'Visits', 'data' => $data]]],
            'notes' => ['Visit types: ' . ($types->map(fn ($n, $t) => self::label($t) . ' ' . $n)->implode(', ') ?: 'none') . '.'],
        ];
    }
}
