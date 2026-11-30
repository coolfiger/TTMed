<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;

class InventoryMovements extends Report
{
    public function key(): string { return 'inventory_movements'; }
    public function title(): string { return 'Stock movements'; }
    public function category(): string { return self::OPERATIONAL; }
    public function description(): string { return 'Stock received, used, adjusted and written off per item, with who made each change.'; }

    public function run(ReportFilters $f): array
    {
        $t = $this->between($this->branch($this->db()->table('inventory_transactions'), $f, 'inventory_transactions.branch_id'), $f, 'inventory_transactions.created_at')
            ->join('inventory_items', 'inventory_items.id', '=', 'inventory_transactions.inventory_item_id')
            ->get(['inventory_items.name', 'inventory_items.unit', 'inventory_transactions.transaction_type', 'inventory_transactions.quantity']);
        $types = $t->pluck('transaction_type')->unique()->sort()->values()->all();
        $rows = [];
        foreach ($t->groupBy('name') as $item => $list) {
            $row = ['item' => $item, 'unit' => $list->first()->unit, 'movements' => $list->count()];
            foreach ($types as $ty) $row['t_' . $ty] = (float) $list->where('transaction_type', $ty)->sum(fn ($x) => abs($x->quantity));
            $rows[] = $row;
        }
        $columns = ['item' => ['label' => 'Item'], 'unit' => ['label' => 'Unit'], 'movements' => ['label' => 'Movements', 'type' => 'int']];
        foreach ($types as $ty) $columns['t_' . $ty] = ['label' => self::label($ty), 'type' => 'decimal'];
        $cards = [self::card('Stock movements', $t->count())];
        foreach ($types as $ty) $cards[] = self::card(self::label($ty), $t->where('transaction_type', $ty)->count(), 'transactions');
        return ['cards' => $cards, 'columns' => $columns, 'rows' => $rows];
    }
}
