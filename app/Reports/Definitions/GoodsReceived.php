<?php

namespace App\Reports\Definitions;

use App\Reports\PurchasingReport;
use App\Reports\ReportFilters;

class GoodsReceived extends PurchasingReport
{
    public function key(): string { return 'goods_received'; }
    public function title(): string { return 'Goods received'; }
    public function description(): string { return 'Every batch received into stock, with purchase order, supplier, invoice, lot and expiry.'; }
    public function searchHint(): string { return 'PO, supplier no., invoice, item or lot'; }

    public function run(ReportFilters $f): array
    {
        $q = $this->db()->table('inventory_receipt_lines as rl')
            ->join('inventory_receipts as r', 'r.id', '=', 'rl.receipt_id')
            ->join('inventory_items as i', 'i.id', '=', 'rl.item_id')
            ->leftJoin('inventory_suppliers as s', 's.id', '=', 'r.supplier_id')
            ->leftJoin('purchase_orders as po', 'po.id', '=', 'r.purchase_order_id')
            ->leftJoin('inventory_locations as l', 'l.id', '=', 'rl.location_id')
            ->leftJoin('users as u', 'u.id', '=', 'r.received_by');
        $q = $this->search($this->between($this->branch($q, $f, 'r.branch_id'), $f, 'r.received_on'), $f,
            ['po.po_number', 's.supplier_number', 's.name', 'r.supplier_invoice_number', 'r.invoice_number', 'i.name', 'i.code', 'rl.lot_number']);
        $lines = $q->orderBy('r.received_on')->orderBy('rl.id')->get([
            'r.id as receipt_id', 'r.received_on', 'po.po_number', 's.supplier_number', 's.name as supplier', 'r.supplier_invoice_number', 'r.invoice_number',
            'i.code', 'i.name as item', 'i.unit', 'rl.lot_number', 'rl.expiry_date', 'rl.quantity', 'rl.unit_cost', 'l.name as store', 'u.name as received_by']);

        $rows = $lines->map(fn ($l) => [
            'received_on' => $l->received_on, 'po_number' => $l->po_number ?: 'No order',
            'supplier_number' => $l->supplier_number, 'supplier' => $l->supplier ?: '—',
            'invoice' => $l->supplier_invoice_number ?: $l->invoice_number,
            'item' => $l->item . ' (' . $l->code . ')', 'lot' => $l->lot_number, 'expiry' => $l->expiry_date,
            'quantity' => (int) $l->quantity, 'unit' => $l->unit, 'unit_cost' => (int) $l->unit_cost,
            'value' => (int) ($l->quantity * $l->unit_cost), 'store' => $l->store, 'received_by' => $l->received_by,
        ])->all();

        $withPo = $lines->whereNotNull('po_number');
        return [
            'cards' => [
                self::card('Deliveries', $lines->pluck('receipt_id')->unique()->count()),
                self::card('Batches received', count($rows)),
                self::card('Value received', array_sum(array_column($rows, 'value')), 'At cost, before VAT', 'normal', 'money'),
                self::card('Received without an order', $lines->whereNull('po_number')->pluck('receipt_id')->unique()->count(), 'Deliveries not linked to a purchase order',
                    $lines->whereNull('po_number')->count() ? 'warn' : 'normal'),
            ],
            'columns' => [
                'received_on' => ['label' => 'Received', 'type' => 'date'], 'po_number' => ['label' => 'PO no.'],
                'supplier_number' => ['label' => 'Supplier no.'], 'supplier' => ['label' => 'Supplier'], 'invoice' => ['label' => 'Invoice'],
                'item' => ['label' => 'Item'], 'lot' => ['label' => 'Lot / batch'], 'expiry' => ['label' => 'Expiry', 'type' => 'date'],
                'quantity' => ['label' => 'Qty', 'type' => 'int', 'total' => false], 'unit' => ['label' => 'Unit'],
                'unit_cost' => ['label' => 'Unit cost', 'type' => 'money', 'total' => false], 'value' => ['label' => 'Value', 'type' => 'money'],
                'store' => ['label' => 'Into'], 'received_by' => ['label' => 'Received by'],
            ],
            'rows' => $rows,
            'notes' => $withPo->count() < $lines->count() ? ['Deliveries without a purchase order were received directly in Inventory → Receive stock.'] : [],
        ];
    }
}
