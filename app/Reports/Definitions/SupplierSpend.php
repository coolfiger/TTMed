<?php

namespace App\Reports\Definitions;

use App\Models\Tenant\PurchaseOrder;
use App\Reports\PurchasingReport;
use App\Reports\ReportFilters;

class SupplierSpend extends PurchasingReport
{
    public function key(): string { return 'supplier_spend'; }
    public function title(): string { return 'Supplier spend & performance'; }
    public function description(): string { return 'What was ordered from and delivered by each supplier, how long deliveries took and how often they were on time.'; }
    public function searchHint(): string { return 'Supplier no., name or code'; }

    public function run(ReportFilters $f): array
    {
        $sup = $this->search($this->db()->table('inventory_suppliers as s'), $f, ['s.supplier_number', 's.name', 's.code'])
            ->get(['s.id', 's.supplier_number', 's.name', 's.payment_terms_days'])->keyBy('id');

        $orders = $this->between($this->branch($this->db()->table('purchase_orders as po'), $f, 'po.branch_id'), $f, 'po.order_date')
            ->whereIn('po.supplier_id', $sup->keys())->whereNotIn('po.status', ['draft', 'cancelled'])
            ->get(['po.supplier_id', 'po.total', 'po.order_date', 'po.expected_date', 'po.received_at', 'po.status'])->groupBy('supplier_id');

        $received = $this->between($this->branch($this->db()->table('inventory_receipts as r'), $f, 'r.branch_id'), $f, 'r.received_on')
            ->join('inventory_receipt_lines as rl', 'rl.receipt_id', '=', 'r.id')
            ->whereIn('r.supplier_id', $sup->keys())
            ->selectRaw('r.supplier_id, count(distinct r.id) as deliveries, sum(rl.quantity * rl.unit_cost) as value')
            ->groupBy('r.supplier_id')->get()->keyBy('supplier_id');

        $open = $this->branch($this->db()->table('purchase_orders as po'), $f, 'po.branch_id')
            ->join('purchase_order_lines as pl', 'pl.purchase_order_id', '=', 'po.id')
            ->whereIn('po.supplier_id', $sup->keys())->whereIn('po.status', PurchaseOrder::RECEIVABLE)
            ->get(['po.supplier_id', 'pl.quantity', 'pl.quantity_received', 'pl.quantity_cancelled', 'pl.unit_cost'])->groupBy('supplier_id');

        $rows = [];
        foreach ($sup as $id => $s) {
            $os = $orders[$id] ?? collect();
            $rc = $received[$id] ?? null;
            $op = $open[$id] ?? collect();
            if ($os->isEmpty() && !$rc && $op->isEmpty()) continue;

            $done = $os->filter(fn ($o) => $o->received_at);
            $leads = $done->map(fn ($o) => self::days($o->order_date, $o->received_at))->filter(fn ($d) => $d !== null);
            $dated = $done->filter(fn ($o) => $o->expected_date);
            $onTime = $dated->filter(fn ($o) => substr($o->received_at, 0, 10) <= substr($o->expected_date, 0, 10))->count();

            $rows[] = [
                'supplier_number' => $s->supplier_number, 'supplier' => $s->name,
                'orders' => $os->count(), 'ordered' => (int) $os->sum('total'),
                'deliveries' => (int) ($rc->deliveries ?? 0), 'received' => (int) ($rc->value ?? 0),
                'outstanding' => (int) $op->sum(fn ($l) => max(0, $l->quantity - $l->quantity_received - $l->quantity_cancelled) * $l->unit_cost),
                'lead_days' => $leads->count() ? round($leads->avg(), 1) : null,
                'on_time' => $dated->count() ? round($onTime / $dated->count() * 100, 1) : null,
                'terms' => $s->payment_terms_days ? 'Net ' . $s->payment_terms_days : 'Cash',
            ];
        }
        usort($rows, fn ($a, $b) => $b['received'] <=> $a['received'] ?: $b['ordered'] <=> $a['ordered']);

        $top = array_slice($rows, 0, 10);
        return [
            'cards' => [
                self::card('Suppliers used', count(array_filter($rows, fn ($r) => $r['orders'] || $r['deliveries']))),
                self::card('Ordered', array_sum(array_column($rows, 'ordered')), 'Order totals incl. VAT', 'normal', 'money'),
                self::card('Received into stock', array_sum(array_column($rows, 'received')), 'At cost, before VAT', 'normal', 'money'),
                self::card('Outstanding on open orders', array_sum(array_column($rows, 'outstanding')), 'As of today', 'normal', 'money'),
            ],
            'columns' => [
                'supplier_number' => ['label' => 'Supplier no.'], 'supplier' => ['label' => 'Supplier'],
                'orders' => ['label' => 'Orders', 'type' => 'int'], 'ordered' => ['label' => 'Ordered', 'type' => 'money'],
                'deliveries' => ['label' => 'Deliveries', 'type' => 'int'], 'received' => ['label' => 'Received', 'type' => 'money'],
                'outstanding' => ['label' => 'Outstanding', 'type' => 'money'],
                'lead_days' => ['label' => 'Avg days to deliver', 'type' => 'decimal'], 'on_time' => ['label' => 'On time', 'type' => 'percent'],
                'terms' => ['label' => 'Terms'],
            ],
            'rows' => $rows,
            'chart' => $top ? ['type' => 'bar', 'labels' => array_column($top, 'supplier'), 'series' => [['label' => 'Received', 'data' => array_column($top, 'received')]], 'money' => true, 'horizontal' => true] : null,
            'notes' => ['Days to deliver and on-time rate count fully received orders raised in the period. Outstanding is for all open orders, whatever their date.'],
        ];
    }
}
