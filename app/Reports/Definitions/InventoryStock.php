<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;

class InventoryStock extends Report
{
    public function key(): string { return 'inventory_stock'; }
    public function title(): string { return 'Stock levels & expiry'; }
    public function category(): string { return self::OPERATIONAL; }
    public function description(): string { return 'Current stock with low-stock and out-of-stock flags, items expiring in the next 90 days and stock value.'; }
    public function usesDateRange(): bool { return false; }
    public function usesBranch(): bool { return false; }

    public function run(ReportFilters $f): array
    {
        $cats = $this->db()->table('inventory_categories')->pluck('name', 'id');
        $soon = now()->addDays(90)->toDateString();
        $rows = $this->db()->table('inventory_items')->where('is_active', true)->orderBy('name')->get()->map(function ($i) use ($cats, $soon) {
            $flag = $i->quantity_on_hand <= 0 ? 'Out of stock' : ($i->reorder_level !== null && $i->quantity_on_hand <= $i->reorder_level ? 'Reorder' : 'OK');
            if ($i->track_expiry && $i->expiry_date) {
                if ($i->expiry_date < now()->toDateString()) $flag = 'Expired';
                elseif ($i->expiry_date <= $soon && $flag === 'OK') $flag = 'Expiring soon';
            }
            return ['item' => $i->name, 'code' => $i->code, 'category' => $cats[$i->category_id] ?? '—', 'on_hand' => (float) $i->quantity_on_hand, 'unit' => $i->unit,
                    'reorder_level' => $i->reorder_level, 'reorder_qty' => $i->reorder_quantity, 'expiry' => $i->track_expiry ? $i->expiry_date : null,
                    'value' => (int) round(((float) $i->quantity_on_hand) * (int) $i->unit_cost), 'supplier' => $i->supplier, 'status' => $flag];
        })->all();
        $n = fn ($s) => count(array_filter($rows, fn ($r) => $r['status'] === $s));
        usort($rows, fn ($a, $b) => [array_search($a['status'], ['Expired', 'Out of stock', 'Reorder', 'Expiring soon', 'OK']), $a['item']] <=> [array_search($b['status'], ['Expired', 'Out of stock', 'Reorder', 'Expiring soon', 'OK']), $b['item']]);
        return [
            'cards' => [self::card('Items', count($rows)), self::card('Out of stock', $n('Out of stock'), null, $n('Out of stock') ? 'alert' : 'normal'),
                        self::card('Below reorder level', $n('Reorder'), null, $n('Reorder') ? 'warn' : 'normal'),
                        self::card('Expired / expiring in 90 days', $n('Expired') + $n('Expiring soon'), null, $n('Expired') ? 'alert' : ($n('Expiring soon') ? 'warn' : 'normal')),
                        self::card('Stock value', array_sum(array_column($rows, 'value')), 'At unit cost', 'normal', 'money')],
            'columns' => ['item' => ['label' => 'Item'], 'code' => ['label' => 'Code'], 'category' => ['label' => 'Category'], 'on_hand' => ['label' => 'On hand', 'type' => 'decimal'],
                          'unit' => ['label' => 'Unit'], 'reorder_level' => ['label' => 'Reorder level', 'type' => 'int'], 'reorder_qty' => ['label' => 'Reorder qty', 'type' => 'int'],
                          'expiry' => ['label' => 'Expiry', 'type' => 'date'], 'value' => ['label' => 'Value', 'type' => 'money'], 'supplier' => ['label' => 'Supplier'], 'status' => ['label' => 'Status']],
            'rows' => $rows,
            'notes' => ['Stock is held centre-wide, so this report covers all branches.'],
        ];
    }
}
