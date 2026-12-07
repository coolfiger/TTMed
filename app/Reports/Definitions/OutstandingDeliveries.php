<?php

namespace App\Reports\Definitions;

use App\Models\Tenant\PurchaseOrder;
use App\Reports\PurchasingReport;
use App\Reports\ReportFilters;

class OutstandingDeliveries extends PurchasingReport
{
    public function key(): string { return 'outstanding_deliveries'; }
    public function title(): string { return 'Outstanding deliveries'; }
    public function description(): string { return 'Items on approved or ordered purchase orders that have not arrived yet, oldest and most overdue first.'; }
    public function searchHint(): string { return 'PO no., supplier no., supplier or item'; }
    public function usesDateRange(): bool { return false; }

    public function run(ReportFilters $f): array
    {
        $q = $this->db()->table('purchase_order_lines as pl')
            ->join('purchase_orders as po', 'po.id', '=', 'pl.purchase_order_id')
            ->join('inventory_suppliers as s', 's.id', '=', 'po.supplier_id')
            ->join('inventory_items as i', 'i.id', '=', 'pl.item_id')
            ->whereIn('po.status', PurchaseOrder::RECEIVABLE)
            ->whereRaw('pl.quantity_received + pl.quantity_cancelled < pl.quantity');
        $q = $this->search($this->branch($q, $f, 'po.branch_id'), $f, ['po.po_number', 's.supplier_number', 's.name', 'i.name', 'i.code']);
        $lines = $q->get(['po.id as po_id', 'po.po_number', 'po.status', 'po.order_date', 'po.expected_date', 's.supplier_number', 's.name as supplier',
            'pl.description', 'i.unit', 'pl.quantity', 'pl.quantity_received', 'pl.quantity_cancelled', 'pl.unit_cost']);

        $today = now()->toDateString();
        $rows = $lines->map(function ($l) use ($today) {
            $left = $l->quantity - $l->quantity_received - $l->quantity_cancelled;
            $late = $l->expected_date && substr($l->expected_date, 0, 10) < $today ? self::days($l->expected_date, $today) : 0;
            return [
                'po_number' => $l->po_number, 'status' => PurchaseOrder::STATUSES[$l->status] ?? $l->status,
                'supplier_number' => $l->supplier_number, 'supplier' => $l->supplier,
                'order_date' => $l->order_date, 'expected_date' => $l->expected_date, 'days_late' => $late,
                'item' => $l->description, 'ordered' => (int) $l->quantity, 'received' => (int) $l->quantity_received,
                'outstanding' => (int) $left, 'unit' => $l->unit, 'value' => (int) ($left * $l->unit_cost),
            ];
        })->sortBy([['days_late', 'desc'], ['order_date', 'asc']])->values()->all();

        $late = array_filter($rows, fn ($r) => $r['days_late'] > 0);
        return [
            'cards' => [
                self::card('Orders waiting', $lines->pluck('po_id')->unique()->count()),
                self::card('Items outstanding', count($rows)),
                self::card('Value outstanding', array_sum(array_column($rows, 'value')), 'At order cost, before VAT', 'normal', 'money'),
                self::card('Overdue items', count($late), 'Past the required-by date', $late ? 'alert' : 'normal'),
            ],
            'columns' => [
                'po_number' => ['label' => 'PO no.'], 'status' => ['label' => 'Status'],
                'supplier_number' => ['label' => 'Supplier no.'], 'supplier' => ['label' => 'Supplier'],
                'order_date' => ['label' => 'Ordered', 'type' => 'date'], 'expected_date' => ['label' => 'Required by', 'type' => 'date'],
                'days_late' => ['label' => 'Days late', 'type' => 'int', 'total' => false], 'item' => ['label' => 'Item'],
                'ordered' => ['label' => 'Ordered', 'type' => 'int', 'total' => false], 'received' => ['label' => 'Received', 'type' => 'int', 'total' => false],
                'outstanding' => ['label' => 'Outstanding', 'type' => 'int', 'total' => false], 'unit' => ['label' => 'Unit'],
                'value' => ['label' => 'Value', 'type' => 'money'],
            ],
            'rows' => $rows,
        ];
    }
}
