<?php

namespace App\Reports\Definitions;

use App\Reports\BillableStatuses;
use App\Reports\Report;
use App\Reports\ReportFilters;

class RevenueSummary extends Report
{
    public function key(): string { return 'revenue_summary'; }
    public function title(): string { return 'Revenue summary'; }
    public function category(): string { return self::FINANCIAL; }
    public function description(): string { return 'Invoiced, discounted and collected amounts by day, with what is still outstanding.'; }

    public function run(ReportFilters $f): array
    {
        $inv = $this->between($this->branch($this->db()->table('invoices'), $f, 'branch_id'), $f, 'created_at')
            ->whereNotIn('status', BillableStatuses::EXCLUDED)
            ->selectRaw($this->dateExpr('created_at') . ' AS d, COUNT(*) AS n, SUM(total) AS total, SUM(discount) AS discount, SUM(amount_due) AS due, SUM(insurance_portion) AS ins')
            ->groupBy('d')->get()->keyBy('d');
        $pay = $this->between($this->branch($this->db()->table('payments'), $f, 'branch_id'), $f, 'created_at')
            ->where(fn ($q) => $q->whereNull('voided')->orWhere('voided', false))
            ->selectRaw($this->dateExpr('created_at') . ' AS d, SUM(amount) AS amt')
            ->groupBy('d')->pluck('amt', 'd');

        $rows = [];
        $dates = collect($inv->keys())->merge($pay->keys())->unique()->sort()->values();
        foreach ($dates as $d) {
            $i = $inv[$d] ?? null;
            $rows[] = ['date' => $d, 'invoices' => (int) ($i->n ?? 0), 'invoiced' => (int) ($i->total ?? 0), 'discount' => (int) ($i->discount ?? 0),
                       'insurance' => (int) ($i->ins ?? 0), 'collected' => (int) ($pay[$d] ?? 0), 'due' => (int) ($i->due ?? 0)];
        }
        $sum = fn ($k) => array_sum(array_column($rows, $k));
        [$labels, $invoiced] = self::dailySeries($f, array_column($rows, 'invoiced', 'date'));
        [, $collected] = self::dailySeries($f, array_column($rows, 'collected', 'date'));

        return [
            'cards' => [
                self::card('Invoiced', $sum('invoiced'), $sum('invoices') . ' invoices', 'normal', 'money'),
                self::card('Collected', $sum('collected'), 'Payments received in period', 'normal', 'money'),
                self::card('Still outstanding', $sum('due'), 'On invoices raised in period', $sum('due') > 0 ? 'warn' : 'normal', 'money'),
                self::card('Average invoice', $sum('invoices') ? intdiv($sum('invoiced'), $sum('invoices')) : 0, null, 'normal', 'money'),
            ],
            'columns' => [
                'date' => ['label' => 'Date', 'type' => 'date'], 'invoices' => ['label' => 'Invoices', 'type' => 'int'],
                'invoiced' => ['label' => 'Invoiced', 'type' => 'money'], 'discount' => ['label' => 'Discounts', 'type' => 'money'],
                'insurance' => ['label' => 'Insurance portion', 'type' => 'money'], 'collected' => ['label' => 'Collected', 'type' => 'money'],
                'due' => ['label' => 'Outstanding', 'type' => 'money'],
            ],
            'rows' => $rows,
            'chart' => ['type' => 'bar', 'labels' => $labels, 'money' => true, 'series' => [['label' => 'Invoiced', 'data' => $invoiced], ['label' => 'Collected', 'data' => $collected]]],
            'notes' => ['Draft, cancelled and void invoices are excluded. Voided payments are excluded.'],
        ];
    }
}
