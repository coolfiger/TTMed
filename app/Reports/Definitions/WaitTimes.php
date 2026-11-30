<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;

class WaitTimes extends Report
{
    public function key(): string { return 'wait_times'; }
    public function title(): string { return 'Waiting times'; }
    public function category(): string { return self::OPERATIONAL; }
    public function description(): string { return 'How long patients wait at each stage: check-in to nurse, nurse to doctor, time with the doctor and the whole visit.'; }
    public function usesDoctor(): bool { return true; }

    public function run(ReportFilters $f): array
    {
        $m = fn ($a, $b) => 'AVG(CASE WHEN ' . $a . ' IS NOT NULL AND ' . $b . ' IS NOT NULL THEN ' . $this->minutesExpr($a, $b) . ' END)';
        $rows = $this->doctor($this->onDates($this->branch($this->db()->table('encounters'), $f, 'branch_id'), $f, 'encounter_date'), $f, 'doctor_id')
            ->selectRaw($this->dateExpr('encounter_date') . ' AS d, COUNT(*) AS n, '
                . $m('checked_in_at', 'seen_by_nurse_at') . ' AS to_nurse, '
                . $m('seen_by_nurse_at', 'seen_by_doctor_at') . ' AS to_doctor, '
                . $m('seen_by_doctor_at', 'completed_at') . ' AS with_doctor, '
                . $m('checked_in_at', 'completed_at') . ' AS total')
            ->groupBy('d')->orderBy('d')->get()
            ->map(fn ($r) => ['date' => $r->d, 'visits' => (int) $r->n, 'to_nurse' => $r->to_nurse, 'to_doctor' => $r->to_doctor, 'with_doctor' => $r->with_doctor, 'total' => $r->total])->all();

        $avg = function ($k) use ($rows) {
            $w = 0; $s = 0;
            foreach ($rows as $r) if ($r[$k] !== null) { $s += $r[$k] * $r['visits']; $w += $r['visits']; }
            return $w ? $s / $w : null;
        };
        $waitDoctor = $avg('to_doctor');
        [$labels, $data] = self::dailySeries($f, array_map(fn ($r) => round((float) $r['total']), array_column($rows, null, 'date')));
        return [
            'cards' => [self::card('Check-in → nurse', $avg('to_nurse'), 'Average', 'normal', 'minutes'),
                        self::card('Nurse → doctor', $waitDoctor, 'Average', $waitDoctor !== null && $waitDoctor > 60 ? 'warn' : 'normal', 'minutes'),
                        self::card('Time with doctor', $avg('with_doctor'), 'Average', 'normal', 'minutes'),
                        self::card('Whole visit', $avg('total'), 'Check-in to completion', 'normal', 'minutes')],
            'columns' => ['date' => ['label' => 'Date', 'type' => 'date'], 'visits' => ['label' => 'Visits', 'type' => 'int'], 'to_nurse' => ['label' => 'To nurse', 'type' => 'minutes'],
                          'to_doctor' => ['label' => 'Nurse to doctor', 'type' => 'minutes'], 'with_doctor' => ['label' => 'With doctor', 'type' => 'minutes'], 'total' => ['label' => 'Whole visit', 'type' => 'minutes']],
            'rows' => $rows,
            'chart' => ['type' => 'line', 'labels' => $labels, 'series' => [['label' => 'Whole visit (minutes)', 'data' => $data]]],
            'notes' => ['Averages use only visits where both times were recorded.'],
        ];
    }
}
