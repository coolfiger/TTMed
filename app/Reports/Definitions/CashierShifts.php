<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;

class CashierShifts extends Report
{
    public function key(): string { return 'cashier_shifts'; }
    public function title(): string { return 'Cashier shifts & variances'; }
    public function category(): string { return self::FINANCIAL; }
    public function description(): string { return 'Every till shift with opening float, expected and counted cash, variance and who approved it.'; }

    public function run(ReportFilters $f): array
    {
        $users = $this->userNames();
        $branches = $this->db()->table('branches')->pluck('name', 'id');
        $shifts = $this->between($this->branch($this->db()->table('cashier_shifts'), $f, 'branch_id'), $f, 'opened_at')->orderBy('opened_at')->get();

        $rows = $shifts->map(fn ($s) => [
            'opened' => $s->opened_at, 'closed' => $s->closed_at, 'branch' => $branches[$s->branch_id] ?? '—',
            'cashier' => $users[$s->cashier_id] ?? '—', 'status' => self::label($s->status),
            'float' => (int) $s->opening_float, 'expected' => $s->expected_cash !== null ? (int) $s->expected_cash : null,
            'actual' => $s->actual_cash !== null ? (int) $s->actual_cash : null, 'variance' => $s->variance !== null ? (int) $s->variance : null,
            'approved_by' => $s->approved_by ? ($users[$s->approved_by] ?? '—') : '—',
        ])->all();
        $variance = array_sum(array_map(fn ($r) => $r['variance'] ?? 0, $rows));
        $short = count(array_filter($rows, fn ($r) => ($r['variance'] ?? 0) < 0));
        $unapproved = count(array_filter($rows, fn ($r) => $r['approved_by'] === '—' && $r['closed']));

        return [
            'cards' => [
                self::card('Shifts', count($rows)),
                self::card('Net variance', $variance, $variance < 0 ? 'Cash short overall' : null, $variance < 0 ? 'alert' : 'normal', 'money'),
                self::card('Shifts short', $short, null, $short ? 'warn' : 'normal'),
                self::card('Closed, not yet approved', $unapproved, null, $unapproved ? 'warn' : 'normal'),
            ],
            'columns' => [
                'opened' => ['label' => 'Opened', 'type' => 'datetime'], 'closed' => ['label' => 'Closed', 'type' => 'datetime'],
                'branch' => ['label' => 'Branch'], 'cashier' => ['label' => 'Cashier'], 'status' => ['label' => 'Status'],
                'float' => ['label' => 'Opening float', 'type' => 'money'], 'expected' => ['label' => 'Expected cash', 'type' => 'money'],
                'actual' => ['label' => 'Counted cash', 'type' => 'money'], 'variance' => ['label' => 'Variance', 'type' => 'money'],
                'approved_by' => ['label' => 'Approved by'],
            ],
            'rows' => $rows,
        ];
    }
}
