<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;

class PaymentsByMethod extends Report
{
    public function key(): string { return 'payments_by_method'; }
    public function title(): string { return 'Payments by method'; }
    public function category(): string { return self::FINANCIAL; }
    public function description(): string { return 'Cash, LINX, card and cheque takings by day — use it to reconcile the till and bank deposits.'; }

    public function run(ReportFilters $f): array
    {
        $q = $this->between($this->branch($this->db()->table('payments'), $f, 'branch_id'), $f, 'created_at')
            ->where(fn ($q) => $q->whereNull('voided')->orWhere('voided', false))
            ->selectRaw($this->dateExpr('created_at') . ' AS d, payment_method AS m, COUNT(*) AS n, SUM(amount) AS amt')
            ->groupBy('d', 'm')->orderBy('d')->get();

        $methods = $q->pluck('m')->unique()->sort()->values()->all();
        $rows = []; $totals = [];
        foreach ($q->groupBy('d') as $d => $items) {
            $row = ['date' => $d, 'count' => 0, 'total' => 0];
            foreach ($items as $i) {
                $row['m_' . $i->m] = (int) $i->amt;
                $row['count'] += (int) $i->n;
                $row['total'] += (int) $i->amt;
                $totals[$i->m] = ($totals[$i->m] ?? 0) + (int) $i->amt;
            }
            $rows[] = $row;
        }
        $columns = ['date' => ['label' => 'Date', 'type' => 'date']];
        foreach ($methods as $m) $columns['m_' . $m] = ['label' => $m === 'linx' ? 'LINX' : self::label($m), 'type' => 'money'];
        $columns += ['count' => ['label' => 'Payments', 'type' => 'int'], 'total' => ['label' => 'Total', 'type' => 'money']];

        $cards = [self::card('Total collected', array_sum($totals), array_sum(array_column($rows, 'count')) . ' payments', 'normal', 'money')];
        foreach ($totals as $m => $amt) $cards[] = self::card($m === 'linx' ? 'LINX' : self::label($m), $amt, null, 'normal', 'money');

        return [
            'cards' => $cards, 'columns' => $columns, 'rows' => $rows,
            'chart' => $totals ? ['type' => 'bar', 'money' => true, 'labels' => array_map(fn ($m) => $m === 'linx' ? 'LINX' : self::label($m), array_keys($totals)), 'series' => [['label' => 'Collected', 'data' => array_values($totals)]]] : null,
            'notes' => ['Voided payments are excluded.'],
        ];
    }
}
