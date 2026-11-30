<?php

namespace App\Reports\Definitions;

use App\Reports\BillableStatuses;
use App\Reports\Report;
use App\Reports\ReportFilters;

class RevenueByService extends Report
{
    public function key(): string { return 'revenue_by_service'; }
    public function title(): string { return 'Revenue by service'; }
    public function category(): string { return self::FINANCIAL; }
    public function description(): string { return 'Which consultations, procedures and services bring in revenue, with quantities and category totals.'; }

    public function run(ReportFilters $f): array
    {
        $rows = $this->between($this->branch($this->db()->table('invoice_items')
                ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id'), $f, 'invoices.branch_id'), $f, 'invoices.created_at')
            ->whereNotIn('invoices.status', BillableStatuses::EXCLUDED)
            ->leftJoin('services', 'services.id', '=', 'invoice_items.service_id')
            ->leftJoin('service_categories', 'service_categories.id', '=', 'services.category_id')
            ->selectRaw('COALESCE(services.name, invoice_items.description) AS service, COALESCE(service_categories.name, \'Other\') AS category, SUM(invoice_items.quantity) AS qty, SUM(invoice_items.discount) AS discount, SUM(invoice_items.line_total) AS revenue')
            ->groupByRaw('COALESCE(services.name, invoice_items.description), COALESCE(service_categories.name, \'Other\')')
            ->orderByDesc('revenue')->get()
            ->map(fn ($r) => ['service' => $r->service, 'category' => $r->category, 'qty' => (int) $r->qty, 'discount' => (int) $r->discount, 'revenue' => (int) $r->revenue])->all();

        $total = array_sum(array_column($rows, 'revenue')) ?: 1;
        foreach ($rows as &$r) $r['share'] = round($r['revenue'] / $total * 100, 1);
        unset($r);
        $byCat = [];
        foreach ($rows as $r) $byCat[$r['category']] = ($byCat[$r['category']] ?? 0) + $r['revenue'];
        arsort($byCat);
        $top = array_slice($rows, 0, 10);

        return [
            'cards' => array_merge([self::card('Service revenue', array_sum(array_column($rows, 'revenue')), count($rows) . ' services', 'normal', 'money')],
                array_map(fn ($c, $v) => self::card($c, $v, null, 'normal', 'money'), array_slice(array_keys($byCat), 0, 3), array_slice(array_values($byCat), 0, 3))),
            'columns' => ['service' => ['label' => 'Service'], 'category' => ['label' => 'Category'], 'qty' => ['label' => 'Quantity', 'type' => 'int'],
                          'discount' => ['label' => 'Discounts', 'type' => 'money'], 'revenue' => ['label' => 'Revenue', 'type' => 'money'], 'share' => ['label' => 'Share', 'type' => 'percent']],
            'rows' => $rows,
            'chart' => $top ? ['type' => 'bar', 'money' => true, 'horizontal' => true, 'labels' => array_column($top, 'service'), 'series' => [['label' => 'Revenue', 'data' => array_column($top, 'revenue')]]] : null,
        ];
    }
}
