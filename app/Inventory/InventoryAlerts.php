<?php

namespace App\Inventory;

use App\Models\Tenant\InventoryItem;
use App\Models\Tenant\InventoryMovement;
use App\Services\CentreSettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Stock problems worth acting on, for one branch or the whole centre:
 *   expired · expiring (within each item's warning window) · out of stock · below reorder / min level ·
 *   overstock (above max, or more than N months of cover at current use) · slow-moving · dead stock
 */
class InventoryAlerts
{
    public function __construct(private CentreSettingsService $settings) {}

    public function settings(): array
    {
        return [
            'slow_days'     => (int) $this->settings->get('inventory.slow_moving_days', 90),
            'dead_days'     => (int) $this->settings->get('inventory.dead_stock_days', 180),
            'cover_months'  => (int) $this->settings->get('inventory.overstock_months', 12),
        ];
    }

    public function compute(?int $branchId = null): array
    {
        $cfg = $this->settings();
        $db = DB::connection('tenant');
        $today = CarbonImmutable::today();

        $stock = $db->table('inventory_stock as s')
            ->join('inventory_batches as b', 'b.id', '=', 's.batch_id')
            ->join('inventory_locations as l', 'l.id', '=', 's.location_id')
            ->join('branches as br', 'br.id', '=', 'l.branch_id')
            ->join('inventory_items as i', 'i.id', '=', 's.item_id')
            ->where('s.quantity', '>', 0)->where('i.is_active', true)
            ->when($branchId, fn ($q) => $q->where('l.branch_id', $branchId))
            ->get(['s.item_id', 's.batch_id', 's.location_id', 's.quantity', 'b.lot_number', 'b.expiry_date', 'b.status as batch_status', 'b.unit_cost', 'b.received_on',
                   'l.name as location', 'br.name as branch', 'i.name as item', 'i.unit', 'i.expiry_warn_days', 'i.is_controlled']);

        $expired = $expiring = $blocked = [];
        foreach ($stock as $r) {
            $row = ['item_id' => $r->item_id, 'batch_id' => $r->batch_id, 'location_id' => $r->location_id, 'item' => $r->item, 'lot' => $r->lot_number,
                    'expiry' => $r->expiry_date, 'location' => $branchId ? $r->location : $r->location . ' · ' . $r->branch, 'quantity' => (int) $r->quantity, 'unit' => $r->unit,
                    'value' => (int) $r->quantity * (int) $r->unit_cost];
            if ($r->expiry_date && $r->expiry_date < $today->toDateString()) {
                $expired[] = $row + ['days' => -$today->diffInDays(CarbonImmutable::parse($r->expiry_date))];
            } elseif ($r->expiry_date && $r->expiry_date <= $today->addDays((int) $r->expiry_warn_days ?: 90)->toDateString()) {
                $expiring[] = $row + ['days' => (int) $today->diffInDays(CarbonImmutable::parse($r->expiry_date))];
            }
            if ($r->batch_status !== 'active') $blocked[] = $row + ['status' => $r->batch_status];
        }
        usort($expiring, fn ($a, $b) => $a['days'] <=> $b['days']);

        // Totals per item (usable + unusable) in scope.
        $totals = [];
        foreach ($stock as $r) $totals[$r->item_id] = ($totals[$r->item_id] ?? 0) + (int) $r->quantity;

        $items = InventoryItem::on('tenant')->active()->get(['id', 'name', 'unit', 'reorder_level', 'reorder_quantity', 'max_level', 'created_at']);

        // Use in the last 90 days and the last use date per item (consumption only, not transfers).
        $since = $today->subDays(90);
        $use90 = $db->table('inventory_movements')->whereIn('type', InventoryMovement::CONSUMPTION)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->where('created_at', '>=', $since)->groupBy('item_id')->selectRaw('item_id, -SUM(quantity) as used')->pluck('used', 'item_id');
        $lastUse = $db->table('inventory_movements')->whereIn('type', InventoryMovement::CONSUMPTION)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->groupBy('item_id')->selectRaw('item_id, MAX(created_at) as last')->pluck('last', 'item_id');
        $firstIn = $db->table('inventory_movements')->whereIn('type', ['opening', 'receive', 'transfer_in'])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->groupBy('item_id')->selectRaw('item_id, MIN(created_at) as first')->pluck('first', 'item_id');

        $out = $low = $over = $slow = $dead = [];
        foreach ($items as $it) {
            $qty = $totals[$it->id] ?? 0;
            $used = (int) ($use90[$it->id] ?? 0);
            $perMonth = $used / 3;
            $base = ['item_id' => $it->id, 'item' => $it->name, 'unit' => $it->unit, 'quantity' => $qty, 'used_90' => $used];
            if ($qty <= 0 && ($it->reorder_level > 0 || isset($firstIn[$it->id]))) {
                $out[] = $base + ['reorder_qty' => $it->reorder_quantity];
                continue;
            }
            if ($qty > 0 && $it->reorder_level > 0 && $qty <= $it->reorder_level) {
                $low[] = $base + ['reorder_level' => $it->reorder_level, 'reorder_qty' => $it->reorder_quantity];
            }
            $cover = $perMonth > 0 ? $qty / $perMonth : null;
            if (($it->max_level && $qty > $it->max_level) || ($cover !== null && $cover > $cfg['cover_months'])) {
                $over[] = $base + ['max_level' => $it->max_level, 'months_cover' => $cover !== null ? round($cover, 1) : null];
            }
            if ($qty > 0) {
                $ref = $lastUse[$it->id] ?? ($firstIn[$it->id] ?? null);
                if ($ref) {
                    $idle = (int) CarbonImmutable::parse($ref)->diffInDays($today);
                    if ($idle >= $cfg['dead_days']) $dead[] = $base + ['idle_days' => $idle, 'last_used' => $lastUse[$it->id] ?? null];
                    elseif ($idle >= $cfg['slow_days']) $slow[] = $base + ['idle_days' => $idle, 'last_used' => $lastUse[$it->id] ?? null];
                }
            }
        }

        // Per-location minimum levels (e.g. a treatment room's par).
        $locLow = $db->table('inventory_levels as lv')
            ->join('inventory_locations as l', 'l.id', '=', 'lv.location_id')
            ->join('branches as br', 'br.id', '=', 'l.branch_id')
            ->join('inventory_items as i', 'i.id', '=', 'lv.item_id')
            ->where('i.is_active', true)->where('lv.min_level', '>', 0)
            ->when($branchId, fn ($q) => $q->where('l.branch_id', $branchId))
            ->get(['lv.item_id', 'lv.location_id', 'lv.min_level', 'lv.max_level', 'i.name as item', 'i.unit', 'l.name as location', 'br.name as branch'])
            ->map(function ($lv) use ($db) {
                $q = (int) $db->table('inventory_stock')->where('item_id', $lv->item_id)->where('location_id', $lv->location_id)->sum('quantity');
                return $q < $lv->min_level ? ['item_id' => $lv->item_id, 'item' => $lv->item, 'unit' => $lv->unit, 'location' => $lv->location . ' · ' . $lv->branch,
                    'quantity' => $q, 'min_level' => (int) $lv->min_level, 'top_up' => max(0, (int) ($lv->max_level ?? $lv->min_level) - $q)] : null;
            })->filter()->values()->all();

        $pendingAdj = $db->table('inventory_adjustments')->where('status', 'pending')->count();
        $pendingCounts = $db->table('inventory_counts')->where('status', 'submitted')->count();

        return compact('expired', 'expiring', 'blocked', 'out', 'low', 'locLow', 'over', 'slow', 'dead', 'pendingAdj', 'pendingCounts') + ['config' => $cfg];
    }
}
