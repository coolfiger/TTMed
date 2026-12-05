<?php

namespace App\Reports\Definitions;

use App\Inventory\InventoryAlerts;
use App\Reports\Report;
use App\Reports\ReportFilters;

class InventoryStock extends Report
{
    public function key(): string { return 'inventory_stock'; }
    public function title(): string { return 'Stock levels & expiry'; }
    public function category(): string { return self::OPERATIONAL; }
    public function description(): string { return 'Stock on hand by batch with expiry, plus out-of-stock, low, expiring, slow-moving and overstock flags, and stock value at cost.'; }
    public function usesDateRange(): bool { return false; }

    public function run(ReportFilters $f): array
    {
        $today = now()->toDateString();
        $rows = $this->branch($this->db()->table('inventory_stock as s'), $f, 'l.branch_id')
            ->join('inventory_batches as b', 'b.id', '=', 's.batch_id')
            ->join('inventory_locations as l', 'l.id', '=', 's.location_id')
            ->join('branches as br', 'br.id', '=', 'l.branch_id')
            ->join('inventory_items as i', 'i.id', '=', 's.item_id')
            ->leftJoin('inventory_categories as c', 'c.id', '=', 'i.category_id')
            ->where('s.quantity', '>', 0)
            ->orderBy('i.name')->orderBy('b.expiry_date')
            ->get(['i.name', 'i.code', 'i.unit', 'i.expiry_warn_days', 'c.name as category', 'b.lot_number', 'b.expiry_date', 'b.status', 'b.unit_cost',
                   'l.name as location', 'br.name as branch', 's.quantity'])
            ->map(function ($r) use ($today) {
                $soon = now()->addDays($r->expiry_warn_days ?: 90)->toDateString();
                $status = $r->status !== 'active' ? ucfirst($r->status) : ($r->expiry_date && $r->expiry_date < $today ? 'Expired'
                    : ($r->expiry_date && $r->expiry_date <= $soon ? 'Expiring soon' : 'OK'));
                return ['item' => $r->name, 'code' => $r->code, 'category' => $r->category ?? '—', 'lot' => $r->lot_number, 'expiry' => $r->expiry_date,
                        'location' => $r->location . ' · ' . $r->branch, 'on_hand' => (int) $r->quantity, 'unit' => $r->unit,
                        'value' => (int) $r->quantity * (int) $r->unit_cost, 'status' => $status];
            })->all();

        $a = app(InventoryAlerts::class)->compute($f->branchId ?: null);
        $n = fn ($s) => count(array_filter($rows, fn ($r) => $r['status'] === $s));
        return [
            'cards' => [
                self::card('Batches in stock', count($rows)),
                self::card('Out of stock items', count($a['out']), null, count($a['out']) ? 'alert' : 'normal'),
                self::card('Below reorder level', count($a['low']), null, count($a['low']) ? 'warn' : 'normal'),
                self::card('Expired / expiring batches', $n('Expired') + $n('Expiring soon'), null, $n('Expired') ? 'alert' : ($n('Expiring soon') ? 'warn' : 'normal')),
                self::card('Stock value', array_sum(array_column($rows, 'value')), 'At cost', 'normal', 'money'),
            ],
            'columns' => ['item' => ['label' => 'Item'], 'code' => ['label' => 'Code'], 'category' => ['label' => 'Category'], 'lot' => ['label' => 'Lot'],
                          'expiry' => ['label' => 'Expiry', 'type' => 'date'], 'location' => ['label' => 'Location'], 'on_hand' => ['label' => 'On hand', 'type' => 'int'],
                          'unit' => ['label' => 'Unit'], 'value' => ['label' => 'Value', 'type' => 'money'], 'status' => ['label' => 'Status']],
            'rows' => $rows,
            'notes' => ['Slow-moving (' . count($a['slow']) . '), dead stock (' . count($a['dead']) . ') and overstock (' . count($a['over']) . ') items are listed under Inventory → Alerts.'],
        ];
    }
}
