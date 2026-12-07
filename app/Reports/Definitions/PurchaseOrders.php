<?php

namespace App\Reports\Definitions;

use App\Models\Tenant\PurchaseOrder;
use App\Reports\PurchasingReport;
use App\Reports\ReportFilters;

class PurchaseOrders extends PurchasingReport
{
    public function key(): string { return 'purchase_orders'; }
    public function title(): string { return 'Purchase orders'; }
    public function description(): string { return 'Every purchase order raised in the period, with supplier, status, value and how much has been delivered.'; }
    public function searchHint(): string { return 'PO no., supplier no., supplier or reference'; }

    public function run(ReportFilters $f): array
    {
        $q = $this->db()->table('purchase_orders as po')
            ->join('inventory_suppliers as s', 's.id', '=', 'po.supplier_id')
            ->leftJoin('inventory_locations as l', 'l.id', '=', 'po.location_id')
            ->leftJoin('users as u', 'u.id', '=', 'po.created_by');
        $q = $this->search($this->between($this->branch($q, $f, 'po.branch_id'), $f, 'po.order_date'), $f,
            ['po.po_number', 's.supplier_number', 's.name', 's.code', 'po.supplier_reference']);
        $orders = $q->orderBy('po.order_date')->orderBy('po.id')
            ->get(['po.id', 'po.po_number', 'po.order_date', 'po.expected_date', 'po.status', 'po.total', 'po.supplier_reference',
                   's.supplier_number', 's.name as supplier', 'l.name as store', 'u.name as raised_by']);

        $lines = $this->db()->table('purchase_order_lines')->whereIn('purchase_order_id', $orders->pluck('id'))
            ->get(['purchase_order_id', 'quantity', 'quantity_received', 'quantity_cancelled', 'unit_cost'])->groupBy('purchase_order_id');

        $today = now()->toDateString();
        $rows = [];
        foreach ($orders as $o) {
            $ls = $lines[$o->id] ?? collect();
            $open = in_array($o->status, PurchaseOrder::RECEIVABLE, true);
            $rows[] = [
                'po_number' => $o->po_number, 'order_date' => $o->order_date,
                'supplier_number' => $o->supplier_number, 'supplier' => $o->supplier,
                'reference' => $o->supplier_reference, 'status' => PurchaseOrder::STATUSES[$o->status] ?? $o->status,
                'store' => $o->store,
                'delivered' => $ls->filter(fn ($l) => $l->quantity_received + $l->quantity_cancelled >= $l->quantity)->count() . ' of ' . $ls->count(),
                'total' => (int) $o->total,
                'received_value' => (int) $ls->sum(fn ($l) => $l->quantity_received * $l->unit_cost),
                'outstanding_value' => $open ? (int) $ls->sum(fn ($l) => max(0, $l->quantity - $l->quantity_received - $l->quantity_cancelled) * $l->unit_cost) : 0,
                'expected_date' => $o->expected_date,
                'overdue' => $open && $o->expected_date && substr($o->expected_date, 0, 10) < $today,
                'raised_by' => $o->raised_by,
            ];
        }

        $live = array_filter($rows, fn ($r) => !in_array($r['status'], ['Draft', 'Cancelled'], true));
        $overdue = count(array_filter($rows, fn ($r) => $r['overdue']));
        $rows = array_map(function ($r) {
            $r['expected_date'] = $r['expected_date'] ? \Carbon\Carbon::parse($r['expected_date'])->format('d M Y') . ($r['overdue'] ? ' (late)' : '') : null;
            unset($r['overdue']);
            return $r;
        }, $rows);

        $byStatus = [];
        foreach ($rows as $r) $byStatus[$r['status']] = ($byStatus[$r['status']] ?? 0) + 1;

        return [
            'cards' => [
                self::card('Orders raised', count($rows)),
                self::card('Value ordered', array_sum(array_column($live, 'total')), 'Excludes drafts and cancelled orders', 'normal', 'money'),
                self::card('Still to be delivered', array_sum(array_column($rows, 'outstanding_value')), 'At order cost, before VAT', 'normal', 'money'),
                self::card('Overdue orders', $overdue, 'Past the required-by date', $overdue ? 'warn' : 'normal'),
            ],
            'columns' => [
                'po_number' => ['label' => 'PO no.'], 'order_date' => ['label' => 'Ordered', 'type' => 'date'],
                'supplier_number' => ['label' => 'Supplier no.'], 'supplier' => ['label' => 'Supplier'], 'reference' => ['label' => 'Their ref'],
                'status' => ['label' => 'Status'], 'store' => ['label' => 'Deliver to'], 'expected_date' => ['label' => 'Required by'],
                'delivered' => ['label' => 'Lines delivered'], 'total' => ['label' => 'Order total', 'type' => 'money'],
                'received_value' => ['label' => 'Received', 'type' => 'money'], 'outstanding_value' => ['label' => 'Outstanding', 'type' => 'money'],
                'raised_by' => ['label' => 'Raised by'],
            ],
            'rows' => $rows,
            'chart' => $byStatus ? ['type' => 'bar', 'labels' => array_keys($byStatus), 'series' => [['label' => 'Orders', 'data' => array_values($byStatus)]]] : null,
            'notes' => ['Order totals include VAT and delivery; received and outstanding values are at order cost before VAT.'],
        ];
    }
}
