<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;

class LabActivity extends Report
{
    public function key(): string { return 'lab_activity'; }
    public function title(): string { return 'Laboratory activity'; }
    public function category(): string { return self::CLINICAL; }
    public function description(): string { return 'Lab orders, most-requested tests, abnormal and critical results, and turnaround time from order to result.'; }

    public function run(ReportFilters $f): array
    {
        $orders = fn () => $this->between($this->branch($this->db()->table('lab_orders'), $f, 'lab_orders.branch_id'), $f, 'lab_orders.ordered_at');
        $statuses = $orders()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
        $tat = $orders()->whereNotNull('results_received_at')->selectRaw('AVG(' . $this->minutesExpr('ordered_at', 'results_received_at') . ') AS m')->value('m');
        $results = $orders()->join('lab_results', 'lab_results.lab_order_id', '=', 'lab_orders.id')
            ->selectRaw("lab_results.test_name AS test, COUNT(*) AS n, SUM(CASE WHEN lab_results.flag IS NOT NULL AND lab_results.flag NOT IN ('', 'N', 'normal') THEN 1 ELSE 0 END) AS abnormal, SUM(CASE WHEN lab_results.is_critical = 1 THEN 1 ELSE 0 END) AS critical")
            ->groupBy('lab_results.test_name')->orderByDesc('n')->limit(100)->get();
        $rows = $results->map(fn ($r) => ['test' => $r->test, 'results' => (int) $r->n, 'abnormal' => (int) $r->abnormal, 'critical' => (int) $r->critical,
                                         'abnormal_rate' => $r->n ? round($r->abnormal / $r->n * 100, 1) : 0])->all();
        $critical = array_sum(array_column($rows, 'critical'));
        $open = (int) $statuses->except(['results_received', 'results_reviewed', 'cancelled'])->sum();
        return [
            'cards' => [self::card('Lab orders', (int) $statuses->sum()), self::card('Awaiting results', $open, null, $open ? 'warn' : 'normal'),
                        self::card('Critical results', $critical, null, $critical ? 'alert' : 'normal'), self::card('Average turnaround', $tat, 'Order to result', 'normal', 'minutes')],
            'columns' => ['test' => ['label' => 'Test'], 'results' => ['label' => 'Results', 'type' => 'int'], 'abnormal' => ['label' => 'Abnormal', 'type' => 'int'],
                          'critical' => ['label' => 'Critical', 'type' => 'int'], 'abnormal_rate' => ['label' => 'Abnormal rate', 'type' => 'percent']],
            'rows' => $rows,
            'notes' => ['Order status: ' . ($statuses->map(fn ($n, $s) => self::label($s) . ' ' . $n)->implode(', ') ?: 'none') . '.'],
        ];
    }
}
