<?php

namespace App\Inventory;

use App\Models\Tenant\InventoryBatch;
use App\Models\Tenant\InventoryItem;
use App\Models\Tenant\InventoryLocation;
use App\Models\Tenant\InventoryOpenPack;
use App\Models\Tenant\InventoryStock;
use App\Models\Tenant\User;
use App\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tracking consumables by the box.
 *
 * Converting an item makes the box its counting unit: stock, costs and levels are divided by
 * the pieces per box. A part box left over becomes an "open box" in use at its location.
 * From then on, opening a box takes it out of stock (earliest expiry first) and lists it as in
 * use in that room; marking it finished closes the record and gives "how long a box lasts".
 */
class BoxTracking
{
    public function __construct(private StockService $stock, private AuditService $audit) {}

    /** Reasons conversion can't happen right now, or [] if it can. */
    public function blockers(InventoryItem $item, string $to): array
    {
        $why = [];
        if ($to === 'pack') {
            if (!$item->canTrackByBox()) $why[] = 'Only consumables, reagents and equipment can be tracked by the box. Medicines, vaccines and controlled drugs stay per unit.';
            if ((int) $item->pack_size < 2) $why[] = 'Set how many pieces come in a box ("Units per pack") first.';
            if ($item->byBox()) $why[] = 'Already tracked by the box.';
        } else {
            if (!$item->byBox()) $why[] = 'Already tracked per unit.';
            if (InventoryOpenPack::on('tenant')->where('item_id', $item->id)->whereNull('finished_at')->exists()) $why[] = 'Mark the open boxes finished first.';
        }
        $db = DB::connection('tenant');
        if ($db->table('purchase_order_lines as l')->join('purchase_orders as o', 'o.id', '=', 'l.purchase_order_id')->where('l.item_id', $item->id)
            ->whereIn('o.status', ['draft', 'pending_approval', 'approved', 'ordered', 'partially_received'])->exists()) {
            $why[] = 'This item is on an open purchase order. Receive, close or cancel it first.';
        }
        if ($db->table('inventory_count_lines as l')->join('inventory_counts as c', 'c.id', '=', 'l.count_id')->where('l.item_id', $item->id)
            ->whereIn('c.status', ['open', 'submitted'])->exists()) {
            $why[] = 'A stock take that includes this item is in progress.';
        }
        if ($db->table('inventory_adjustments')->where('item_id', $item->id)->where('status', 'pending')->exists()) {
            $why[] = 'An adjustment for this item is waiting for approval.';
        }
        return $why;
    }

    public function convertToBoxes(User $user, InventoryItem $item): InventoryItem
    {
        $this->stock->require($user, 'inventory.manage');
        if ($why = $this->blockers($item, 'pack')) throw new InventoryException($why[0]);
        $n = (int) $item->pack_size;
        $box = $item->pack_unit ?: 'box';

        DB::connection('tenant')->transaction(function () use ($user, $item, $n, $box) {
            $db = DB::connection('tenant');
            $group = (string) Str::uuid();
            $partBoxes = 0;
            foreach (InventoryStock::on('tenant')->with(['batch', 'location'])->where('item_id', $item->id)->lockForUpdate()->get() as $row) {
                $boxes = intdiv($row->quantity, $n);
                $rest = $row->quantity % $n;
                $row->update(['quantity' => $boxes]);
                {
                    $db->table('inventory_movements')->insert([
                        'group_uuid' => $group, 'item_id' => $item->id, 'batch_id' => $row->batch_id, 'location_id' => $row->location_id,
                        'branch_id' => $row->location->branch_id, 'type' => 'convert', 'quantity' => 0, 'balance_after' => $boxes,
                        'unit_cost' => (int) $row->batch->unit_cost * $n,
                        'reason' => "Now counted in {$box}es of {$n}: " . ($boxes + 0) . " full {$box}" . ($boxes === 1 ? '' : 'es') . ($rest ? ", plus a part {$box} ({$rest} {$item->unit}) moved to in use" : ''),
                        'performed_by' => $user->id, 'created_at' => now(),
                    ]);
                }
                if ($rest > 0) {
                    InventoryOpenPack::on('tenant')->create(['item_id' => $item->id, 'batch_id' => $row->batch_id, 'location_id' => $row->location_id,
                        'branch_id' => $row->location->branch_id, 'opened_at' => now(), 'opened_by' => $user->id,
                        'note' => "Part {$box} from the change to box tracking ({$rest} of {$n} {$item->unit})"]);
                    $partBoxes++;
                }
            }
            $db->table('inventory_batches')->where('item_id', $item->id)->update(['unit_cost' => $db->raw('unit_cost * ' . $n)]);
            $up = fn ($v) => $v === null ? null : (int) ceil($v / $n);
            foreach ($db->table('inventory_levels')->where('item_id', $item->id)->get() as $lv) {
                $db->table('inventory_levels')->where('id', $lv->id)->update(['min_level' => $up($lv->min_level), 'max_level' => $up($lv->max_level)]);
            }
            $item->update([
                'track_by' => 'pack', 'piece_unit' => $item->unit, 'pieces_per_pack' => $n,
                'unit' => $box, 'pack_unit' => null, 'pack_size' => 1,
                'unit_cost' => (int) $item->unit_cost * $n,
                'reorder_level' => $up($item->reorder_level), 'reorder_quantity' => $up($item->reorder_quantity), 'max_level' => $up($item->max_level),
                'quantity_on_hand' => (int) InventoryStock::on('tenant')->where('item_id', $item->id)->sum('quantity'),
            ]);
            $this->audit->logTenant('inventory.item_tracked_by_box', 'inventory_item', $item->id, ['unit' => $item->piece_unit],
                ['unit' => $box, 'pieces_per_box' => $n, 'part_boxes_in_use' => $partBoxes]);
        });
        return $item->fresh();
    }

    public function convertToUnits(User $user, InventoryItem $item): InventoryItem
    {
        $this->stock->require($user, 'inventory.manage');
        if ($why = $this->blockers($item, 'unit')) throw new InventoryException($why[0]);
        $n = max(1, (int) $item->pieces_per_pack);
        DB::connection('tenant')->transaction(function () use ($user, $item, $n) {
            $db = DB::connection('tenant');
            $group = (string) Str::uuid();
            foreach (InventoryStock::on('tenant')->with(['batch', 'location'])->where('item_id', $item->id)->get() as $row) {
                $row->update(['quantity' => $row->quantity * $n]);
                $db->table('inventory_movements')->insert([
                    'group_uuid' => $group, 'item_id' => $item->id, 'batch_id' => $row->batch_id, 'location_id' => $row->location_id,
                    'branch_id' => $row->location->branch_id, 'type' => 'convert', 'quantity' => 0, 'balance_after' => $row->quantity * $n,
                    'unit_cost' => (int) round($row->batch->unit_cost / $n), 'reason' => "Now counted per {$item->piece_unit} ({$n} per {$item->unit})",
                    'performed_by' => $user->id, 'created_at' => now(),
                ]);
            }
            $db->table('inventory_batches')->where('item_id', $item->id)->update(['unit_cost' => $db->raw('ROUND(unit_cost / ' . $n . ')')]);
            foreach ($db->table('inventory_levels')->where('item_id', $item->id)->get() as $lv) {
                $db->table('inventory_levels')->where('id', $lv->id)->update(['min_level' => $lv->min_level * $n, 'max_level' => $lv->max_level === null ? null : $lv->max_level * $n]);
            }
            $box = $item->unit;
            $item->update([
                'track_by' => 'unit', 'unit' => $item->piece_unit ?: 'each', 'pack_unit' => $box, 'pack_size' => $n,
                'piece_unit' => null, 'pieces_per_pack' => null, 'unit_cost' => (int) round($item->unit_cost / $n),
                'reorder_level' => $item->reorder_level * $n, 'reorder_quantity' => $item->reorder_quantity * $n,
                'max_level' => $item->max_level === null ? null : $item->max_level * $n,
                'quantity_on_hand' => (int) InventoryStock::on('tenant')->where('item_id', $item->id)->sum('quantity'),
            ]);
            $this->audit->logTenant('inventory.item_tracked_by_unit', 'inventory_item', $item->id, ['unit' => $box], ['unit' => $item->unit]);
        });
        return $item->fresh();
    }

    /** Open box(es): out of stock now (earliest expiry first), listed as in use at the location. */
    public function open(User $user, InventoryItem $item, InventoryLocation $loc, int $count = 1, ?string $note = null): array
    {
        if (!$item->byBox()) throw new InventoryException("{$item->name} is tracked per unit. Use Record use instead.");
        if ($count < 1 || $count > 50) throw new InventoryException('Open between 1 and 50 boxes at a time.');
        return DB::connection('tenant')->transaction(function () use ($user, $item, $loc, $count, $note) {
            $group = $this->stock->consume($user, $item, $loc, $count, 'Opened for use' . ($note ? " · {$note}" : ''), null, 'open');
            $moves = \App\Models\Tenant\InventoryMovement::on('tenant')->where('group_uuid', $group)->get();
            $packs = [];
            foreach ($moves as $m) {
                for ($i = 0; $i < abs($m->quantity); $i++) {
                    $packs[] = InventoryOpenPack::on('tenant')->create(['item_id' => $item->id, 'batch_id' => $m->batch_id, 'location_id' => $loc->id,
                        'branch_id' => $loc->branch_id, 'movement_id' => $m->id, 'opened_at' => now(), 'opened_by' => $user->id, 'note' => $note ? mb_substr($note, 0, 255) : null]);
                }
            }
            return $packs;
        });
    }

    public function finish(User $user, InventoryOpenPack $pack, ?string $note = null): void
    {
        $this->stock->require($user, 'inventory.count');
        if (!$this->stock->canUseLocation($user, $pack->location)) throw new InventoryException('You can only work with stock in your own branch.');
        if ($pack->finished_at) throw new InventoryException('That box is already marked finished.');
        $pack->update(['finished_at' => now(), 'finished_by' => $user->id, 'note' => $note ? mb_substr(trim(($pack->note ? $pack->note . ' · ' : '') . $note), 0, 255) : $pack->note]);
        $this->audit->logTenant('inventory.box_finished', 'inventory_open_pack', $pack->id, null,
            ['item_id' => $pack->item_id, 'days_open' => (int) $pack->opened_at->diffInDays(now())]);
    }

    /** Average days a box lasts at each location (from the last 20 finished boxes). */
    public function lifespan(InventoryItem $item): array
    {
        $out = [];
        foreach (InventoryOpenPack::on('tenant')->with('location:id,name')->where('item_id', $item->id)->whereNotNull('finished_at')
            ->orderByDesc('finished_at')->limit(20)->get()->groupBy('location_id') as $rows) {
            $out[] = ['location' => $rows->first()->location?->name, 'boxes' => $rows->count(),
                'days' => round($rows->avg(fn ($p) => max(0.1, $p->opened_at->floatDiffInDays($p->finished_at))), 1)];
        }
        return $out;
    }
}
