<?php

namespace App\Reports\Definitions;

use App\Models\Tenant\InventoryMovement;
use App\Reports\Report;
use App\Reports\ReportFilters;

class InventoryMovements extends Report
{
    public function key(): string { return 'inventory_movements'; }
    public function title(): string { return 'Stock movements'; }
    public function category(): string { return self::OPERATIONAL; }
    public function description(): string { return 'Stock received, moved, used, adjusted and written off per item, with value at cost.'; }

    public function run(ReportFilters $f): array
    {
        $t = $this->between($this->branch($this->db()->table('inventory_movements as m'), $f, 'm.branch_id'), $f, 'm.created_at')
            ->join('inventory_items as i', 'i.id', '=', 'm.item_id')
            ->get(['i.name', 'i.unit', 'm.type', 'm.quantity', 'm.unit_cost']);
        $types = array_values(array_intersect(array_keys(InventoryMovement::TYPES), $t->pluck('type')->unique()->all()));
        $rows = [];
        foreach ($t->groupBy('name') as $item => $list) {
            $row = ['item' => $item, 'unit' => $list->first()->unit, 'movements' => $list->count()];
            foreach ($types as $ty) $row['t_' . $ty] = (float) $list->where('type', $ty)->sum(fn ($x) => abs($x->quantity));
            $row['used_value'] = (int) $list->whereIn('type', InventoryMovement::CONSUMPTION)->sum(fn ($x) => abs($x->quantity) * $x->unit_cost);
            $row['loss_value'] = (int) $list->whereIn('type', ['write_off', 'adjust', 'count'])->where('quantity', '<', 0)->sum(fn ($x) => abs($x->quantity) * $x->unit_cost);
            $rows[] = $row;
        }
        usort($rows, fn ($a, $b) => strcmp($a['item'], $b['item']));
        $columns = ['item' => ['label' => 'Item'], 'unit' => ['label' => 'Unit'], 'movements' => ['label' => 'Movements', 'type' => 'int']];
        foreach ($types as $ty) $columns['t_' . $ty] = ['label' => InventoryMovement::TYPES[$ty], 'type' => 'decimal'];
        $columns['used_value'] = ['label' => 'Used (value)', 'type' => 'money'];
        $columns['loss_value'] = ['label' => 'Losses (value)', 'type' => 'money'];
        $cards = [self::card('Stock movements', $t->count()),
                  self::card('Used, at cost', array_sum(array_column($rows, 'used_value')), null, 'normal', 'money'),
                  self::card('Written off / lost, at cost', array_sum(array_column($rows, 'loss_value')), null, array_sum(array_column($rows, 'loss_value')) ? 'warn' : 'normal', 'money')];
        return ['cards' => $cards, 'columns' => $columns, 'rows' => $rows];
    }
}
