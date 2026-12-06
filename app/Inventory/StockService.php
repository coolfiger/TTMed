<?php

namespace App\Inventory;

use App\Models\Tenant\InventoryAdjustment;
use App\Models\Tenant\InventoryBatch;
use App\Models\Tenant\InventoryCount;
use App\Models\Tenant\InventoryItem;
use App\Models\Tenant\InventoryLocation;
use App\Models\Tenant\InventoryMovement;
use App\Models\Tenant\InventoryReceipt;
use App\Models\Tenant\InventoryStock;
use App\Models\Tenant\User;
use App\Services\AuditService;
use App\Services\CentreSettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Every stock change goes through here. Rules enforced on the server, whatever the screen does:
 *   • stock never goes negative; rows are locked while they change
 *   • expired, quarantined or recalled batches can't be issued; picking is first-expiry-first-out
 *   • every change writes an append-only movement row (who, what, where, why, balance after)
 *   • view < count < manage (inventory master); controlled drugs also need inventory.controlled
 *   • adjustments and write-offs above the approval limit, on controlled drugs, or by staff who
 *     aren't inventory masters wait for a different inventory master to approve them
 */
class StockService
{
    public function __construct(private AuditService $audit, private CentreSettingsService $settings) {}

    // ── Permissions ──────────────────────────────────────────────────────

    public function require(User $user, string $perm): void
    {
        if (!$user->hasPermission($perm)) throw new InventoryException('You do not have permission to do this.');
    }

    private function requireForItem(User $user, InventoryItem $item, string $perm): void
    {
        $this->require($user, $perm);
        if ($item->is_controlled && !$user->hasPermission('inventory.controlled')) {
            throw new InventoryException("{$item->name} is a controlled drug. Only staff with controlled-drug access can handle it.");
        }
    }

    /** Staff who only count are limited to their own branch; inventory masters work across branches. */
    public function canUseLocation(User $user, InventoryLocation $loc): bool
    {
        if ($loc->is_active === false) return false;
        if ($user->hasPermission('inventory.manage')) return true;
        return !$user->branch_id || (int) $user->branch_id === (int) $loc->branch_id;
    }

    private function requireLocation(User $user, InventoryLocation $loc): void
    {
        if (!$this->canUseLocation($user, $loc)) throw new InventoryException('You can only work with stock in your own branch.');
    }

    public function approvalLimit(): int
    {
        return app(InventorySettings::class)->get('inventory.approval_limit');
    }

    // ── Core ledger write ───────────────────────────────────────────────

    /**
     * Change one batch at one location by $delta (base units) and record it.
     * Must be called inside a transaction.
     */
    private function post(InventoryBatch $batch, InventoryLocation $loc, int $delta, string $type, ?User $user, array $meta = []): InventoryMovement
    {
        if ($delta === 0) throw new InventoryException('Quantity must not be zero.');
        $db = DB::connection('tenant');

        $row = InventoryStock::on('tenant')->where('batch_id', $batch->id)->where('location_id', $loc->id)->lockForUpdate()->first();
        if (!$row) {
            if ($delta < 0) throw new InventoryException("No stock of lot {$batch->lot_number} at {$loc->name}.");
            $row = InventoryStock::on('tenant')->create(['item_id' => $batch->item_id, 'batch_id' => $batch->id, 'location_id' => $loc->id, 'quantity' => 0]);
            $row = InventoryStock::on('tenant')->whereKey($row->id)->lockForUpdate()->first();
        }
        $new = $row->quantity + $delta;
        if ($new < 0) {
            throw new InventoryException("Only {$row->quantity} left of lot {$batch->lot_number} at {$loc->name}.");
        }
        $row->update(['quantity' => $new]);
        $db->table('inventory_items')->where('id', $batch->item_id)->update([
            'quantity_on_hand' => $db->raw('quantity_on_hand + ' . (int) $delta), 'updated_at' => now(),
        ]);

        return InventoryMovement::on('tenant')->create([
            'group_uuid'     => $meta['group'] ?? (string) Str::uuid(),
            'item_id'        => $batch->item_id,
            'batch_id'       => $batch->id,
            'location_id'    => $loc->id,
            'branch_id'      => $loc->branch_id,
            'type'           => $type,
            'quantity'       => $delta,
            'balance_after'  => $new,
            'unit_cost'      => (int) $batch->unit_cost,
            'reason'         => isset($meta['reason']) ? mb_substr($meta['reason'], 0, 255) : null,
            'reference_type' => $meta['ref_type'] ?? null,
            'reference_id'   => $meta['ref_id'] ?? null,
            'patient_id'     => $meta['patient_id'] ?? null,
            'performed_by'   => $user?->id,
            'approved_by'    => $meta['approved_by'] ?? null,
            'created_at'     => now(),
        ]);
    }

    /**
     * First-expiry-first-out: which usable batches at this location cover $qty.
     * @return array<int, array{0: InventoryBatch, 1: int}>
     */
    public function pickFefo(InventoryItem $item, InventoryLocation $loc, int $qty): array
    {
        $rows = InventoryStock::on('tenant')->with('batch')
            ->where('item_id', $item->id)->where('location_id', $loc->id)->where('quantity', '>', 0)->get()
            ->filter(fn ($s) => $s->batch && $s->batch->isUsable())
            ->sortBy(fn ($s) => [$s->batch->expiry_date?->format('Y-m-d') ?? '9999-12-31', $s->batch->id]);

        $plan = [];
        $left = $qty;
        foreach ($rows as $s) {
            if ($left <= 0) break;
            $take = min($left, $s->quantity);
            $plan[] = [$s->batch, $take];
            $left -= $take;
        }
        if ($left > 0) {
            $have = $qty - $left;
            throw new InventoryException("Not enough usable {$item->name} at {$loc->name}: {$have} available, {$qty} needed.");
        }
        return $plan;
    }

    // ── Receiving ───────────────────────────────────────────────────────

    /**
     * @param array $lines each: item_id, quantity (base units), lot_number, expiry_date (Y-m-d|null), unit_cost (cents)
     */
    public function receive(User $user, InventoryLocation $loc, array $lines, array $header = []): InventoryReceipt
    {
        // Deliveries against a purchase order can be received by purchasing staff; ad-hoc
        // deliveries need an inventory master.
        $perm = !empty($header['purchase_order_id']) && $user->hasPermission('purchasing.receive') ? 'purchasing.receive' : 'inventory.manage';
        $this->require($user, $perm);
        if ($perm === 'inventory.manage') $this->requireLocation($user, $loc);
        if (!$lines) throw new InventoryException('Add at least one item.');

        return DB::connection('tenant')->transaction(function () use ($user, $loc, $lines, $header, $perm) {
            $group = (string) Str::uuid();
            $total = 0;
            $written = [];
            foreach ($lines as $i => $l) {
                $n = $i + 1;
                $item = InventoryItem::on('tenant')->find($l['item_id'] ?? 0) ?? throw new InventoryException("Line {$n}: unknown item.");
                $this->requireForItem($user, $item, $perm);
                $qty = (int) ($l['quantity'] ?? 0);
                if ($qty <= 0) throw new InventoryException("Line {$n} ({$item->name}): quantity must be more than zero.");
                $lot = trim((string) ($l['lot_number'] ?? ''));
                $expiry = $l['expiry_date'] ?? null;
                if ($item->needsBatchDetails() && ($lot === '' || !$expiry)) {
                    throw new InventoryException("Line {$n} ({$item->name}): lot number and expiry date are required.");
                }
                if ($expiry && CarbonImmutable::parse($expiry)->lt(today())) {
                    throw new InventoryException("Line {$n} ({$item->name}): this lot has already expired ({$expiry}).");
                }
                $lot = $lot !== '' ? mb_substr($lot, 0, 60) : 'NOLOT-' . now()->format('Ymd');
                $cost = max(0, (int) ($l['unit_cost'] ?? $item->unit_cost));

                $batch = InventoryBatch::on('tenant')->where('item_id', $item->id)->where('lot_number', $lot)->first();
                if ($batch) {
                    $existing = $batch->expiry_date?->toDateString();
                    if ($expiry && $existing && $existing !== CarbonImmutable::parse($expiry)->toDateString()) {
                        throw new InventoryException("Line {$n} ({$item->name}): lot {$lot} is already on file with expiry {$existing}. Check the expiry date.");
                    }
                } else {
                    $batch = InventoryBatch::on('tenant')->create([
                        'item_id' => $item->id, 'lot_number' => $lot, 'expiry_date' => $expiry,
                        'supplier_id' => $header['supplier_id'] ?? null, 'unit_cost' => $cost,
                        'received_on' => $header['received_on'] ?? today()->toDateString(),
                    ]);
                }
                $this->post($batch, $loc, $qty, 'receive', $user, ['group' => $group, 'reason' => $header['reason'] ?? ($header['invoice_number'] ?? null), 'ref_type' => 'receipt']);
                $item->update(['unit_cost' => $cost, 'supplier_id' => $header['supplier_id'] ?? $item->supplier_id]);
                $total += $qty * $cost;
                $written[] = ['purchase_order_line_id' => $l['po_line_id'] ?? null, 'item_id' => $item->id, 'batch_id' => $batch->id,
                    'location_id' => $loc->id, 'lot_number' => $batch->lot_number, 'expiry_date' => $batch->expiry_date?->toDateString(),
                    'quantity' => $qty, 'unit_cost' => $cost, 'unit_label' => $item->unit, 'note' => isset($l['note']) ? mb_substr((string) $l['note'], 0, 255) : null, 'created_at' => now()];
            }

            $receipt = InventoryReceipt::on('tenant')->create([
                'group_uuid' => $group, 'branch_id' => $loc->branch_id, 'location_id' => $loc->id,
                'supplier_id' => $header['supplier_id'] ?? null, 'invoice_number' => $header['invoice_number'] ?? null,
                'received_on' => $header['received_on'] ?? today()->toDateString(), 'line_count' => count($lines),
                'total_cost' => $total, 'source' => $header['source'] ?? 'manual', 'notes' => $header['notes'] ?? null,
                'received_by' => $user->id, 'purchase_order_id' => $header['purchase_order_id'] ?? null,
                'supplier_invoice_number' => $header['supplier_invoice_number'] ?? null, 'supplier_invoice_total' => $header['supplier_invoice_total'] ?? null,
            ]);
            foreach ($written as $w) DB::connection('tenant')->table('inventory_receipt_lines')->insert($w + ['receipt_id' => $receipt->id]);
            InventoryMovement::on('tenant')->where('group_uuid', $group)->update(['reference_id' => $receipt->id]);
            $this->audit->logTenant('inventory.received', 'inventory_receipt', $receipt->id, null,
                ['location_id' => $loc->id, 'lines' => count($lines), 'total_cost' => $total, 'source' => $receipt->source]);
            return $receipt;
        });
    }

    // ── Transfers and use ───────────────────────────────────────────────

    /** Move stock between locations (also between branches). FEFO unless a batch is given. */
    public function transfer(User $user, InventoryItem $item, InventoryLocation $from, InventoryLocation $to, int $qty, ?InventoryBatch $batch = null, ?string $note = null): string
    {
        $this->requireForItem($user, $item, $from->branch_id === $to->branch_id ? 'inventory.count' : 'inventory.manage');
        $this->requireLocation($user, $from);
        $this->requireLocation($user, $to);
        if ($from->id === $to->id) throw new InventoryException('Choose a different destination.');
        if ($qty <= 0) throw new InventoryException('Quantity must be more than zero.');

        return DB::connection('tenant')->transaction(function () use ($user, $item, $from, $to, $qty, $batch, $note) {
            $group = (string) Str::uuid();
            $plan = $batch ? [[$batch, $qty]] : $this->pickFefo($item, $from, $qty);
            foreach ($plan as [$b, $q]) {
                if ((int) $b->item_id !== (int) $item->id) throw new InventoryException('That batch belongs to a different item.');
                if (!$b->isUsable()) throw new InventoryException("Lot {$b->lot_number} is expired or blocked and can't be moved to use. Write it off instead.");
                $this->post($b, $from, -$q, 'transfer_out', $user, ['group' => $group, 'reason' => 'To ' . $to->name . ($note ? " · {$note}" : '')]);
                $this->post($b, $to, $q, 'transfer_in', $user, ['group' => $group, 'reason' => 'From ' . $from->name . ($note ? " · {$note}" : '')]);
            }
            $this->audit->logTenant('inventory.transferred', 'inventory_item', $item->id, null, ['from' => $from->id, 'to' => $to->id, 'quantity' => $qty]);
            return $group;
        });
    }

    /** Record stock used (FEFO), optionally against a patient. */
    public function consume(User $user, InventoryItem $item, InventoryLocation $loc, int $qty, string $reason, ?int $patientId = null, string $type = 'consume'): string
    {
        $this->requireForItem($user, $item, 'inventory.count');
        $this->requireLocation($user, $loc);
        if ($qty <= 0) throw new InventoryException('Quantity must be more than zero.');
        if ($item->is_controlled && !$patientId) throw new InventoryException('Controlled drugs must be recorded against a patient.');

        return DB::connection('tenant')->transaction(function () use ($user, $item, $loc, $qty, $reason, $patientId, $type) {
            $group = (string) Str::uuid();
            foreach ($this->pickFefo($item, $loc, $qty) as [$b, $q]) {
                $this->post($b, $loc, -$q, $type, $user, ['group' => $group, 'reason' => $reason, 'patient_id' => $patientId]);
            }
            return $group;
        });
    }

    // ── Adjustments and write-offs ──────────────────────────────────────

    public function requestAdjustment(User $user, InventoryBatch $batch, InventoryLocation $loc, string $kind, int $change, string $reason, array $extra = []): InventoryAdjustment
    {
        $item = $batch->item;
        $this->requireForItem($user, $item, 'inventory.count');
        $this->requireLocation($user, $loc);
        if (!in_array($kind, ['adjust', 'write_off'], true)) throw new InventoryException('Unknown adjustment type.');
        if (!isset(InventoryAdjustment::REASONS[$reason])) throw new InventoryException('Choose a reason.');
        if ($change === 0) throw new InventoryException('Quantity must not be zero.');
        if ($kind === 'write_off' && $change > 0) $change = -$change;
        if ($kind === 'write_off' && in_array($item->item_type, ['medicine', 'vaccine'], true) && empty($extra['disposal_method'])) {
            throw new InventoryException('Record how the medicine was disposed of.');
        }
        $onHand = (int) InventoryStock::on('tenant')->where('batch_id', $batch->id)->where('location_id', $loc->id)->value('quantity');
        if ($onHand + $change < 0) throw new InventoryException("Only {$onHand} of lot {$batch->lot_number} at {$loc->name}.");

        $value = abs($change) * (int) $batch->unit_cost;
        $adj = InventoryAdjustment::on('tenant')->create([
            'kind' => $kind, 'item_id' => $item->id, 'batch_id' => $batch->id, 'location_id' => $loc->id,
            'quantity_change' => $change, 'reason' => $reason, 'notes' => $extra['notes'] ?? null,
            'disposal_method' => $extra['disposal_method'] ?? null, 'witness' => $extra['witness'] ?? null,
            'value' => $value, 'status' => 'pending', 'requested_by' => $user->id,
        ]);
        $this->audit->logTenant('inventory.adjustment_requested', 'inventory_adjustment', $adj->id, null,
            ['kind' => $kind, 'item_id' => $item->id, 'change' => $change, 'reason' => $reason, 'value' => $value]);

        if ($this->canSelfApprove($user, $item, $value)) {
            $this->apply($adj, $user, $user);
        }
        return $adj->fresh();
    }

    public function canSelfApprove(User $user, InventoryItem $item, int $value): bool
    {
        return $user->hasPermission('inventory.manage') && !$item->is_controlled && $value <= $this->approvalLimit();
    }

    public function approveAdjustment(User $user, InventoryAdjustment $adj, ?string $note = null): void
    {
        if ($adj->status !== 'pending') throw new InventoryException('This request has already been decided.');
        $this->requireForItem($user, $adj->item, 'inventory.manage');
        if ((int) $adj->requested_by === (int) $user->id) throw new InventoryException('Someone else must approve your own request.');
        $this->apply($adj, $user, User::on('tenant')->find($adj->requested_by), $note);
    }

    public function rejectAdjustment(User $user, InventoryAdjustment $adj, string $note): void
    {
        if ($adj->status !== 'pending') throw new InventoryException('This request has already been decided.');
        $this->requireForItem($user, $adj->item, 'inventory.manage');
        if (trim($note) === '') throw new InventoryException('Give a reason for rejecting.');
        $adj->update(['status' => 'rejected', 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => mb_substr($note, 0, 255)]);
        $this->audit->logTenant('inventory.adjustment_rejected', 'inventory_adjustment', $adj->id, null, ['note' => $note]);
    }

    private function apply(InventoryAdjustment $adj, User $approver, ?User $requester, ?string $note = null): void
    {
        DB::connection('tenant')->transaction(function () use ($adj, $approver, $requester, $note) {
            $label = InventoryAdjustment::REASONS[$adj->reason] ?? $adj->reason;
            $this->post($adj->batch, $adj->location, $adj->quantity_change, $adj->kind, $requester ?? $approver, [
                'reason' => $label . ($adj->notes ? " · {$adj->notes}" : '') . ($adj->disposal_method ? ' · ' . (InventoryAdjustment::DISPOSAL[$adj->disposal_method] ?? '') : ''),
                'ref_type' => 'adjustment', 'ref_id' => $adj->id, 'approved_by' => $approver->id,
            ]);
            if ($adj->reason === 'recalled') $adj->batch->update(['status' => 'recalled']);
            $adj->update(['status' => 'applied', 'decided_by' => $approver->id, 'decided_at' => now(), 'decision_note' => $note]);
        });
        $this->audit->logTenant('inventory.adjustment_applied', 'inventory_adjustment', $adj->id, null,
            ['approved_by' => $approver->id, 'change' => $adj->quantity_change]);
    }

    public function setBatchStatus(User $user, InventoryBatch $batch, string $status, string $why): void
    {
        $this->requireForItem($user, $batch->item, 'inventory.manage');
        if (!in_array($status, ['active', 'quarantined', 'recalled'], true)) throw new InventoryException('Unknown status.');
        $batch->update(['status' => $status, 'notes' => mb_substr($why, 0, 255)]);
        $this->audit->logTenant('inventory.batch_' . $status, 'inventory_batch', $batch->id, null, ['why' => $why]);
    }

    // ── Stock takes ─────────────────────────────────────────────────────

    public function startCount(User $user, InventoryLocation $loc, ?string $notes = null): InventoryCount
    {
        $this->require($user, 'inventory.count');
        $this->requireLocation($user, $loc);
        if (InventoryCount::on('tenant')->where('location_id', $loc->id)->whereIn('status', ['open', 'submitted'])->exists()) {
            throw new InventoryException("A stock take for {$loc->name} is already in progress.");
        }
        return DB::connection('tenant')->transaction(function () use ($user, $loc, $notes) {
            $count = InventoryCount::on('tenant')->create(['branch_id' => $loc->branch_id, 'location_id' => $loc->id, 'status' => 'open', 'notes' => $notes, 'started_by' => $user->id]);
            $rows = InventoryStock::on('tenant')->with('item')->where('location_id', $loc->id)->where('quantity', '>', 0)->get();
            foreach ($rows as $s) {
                if ($s->item->is_controlled && !$user->hasPermission('inventory.controlled')) continue;
                $count->lines()->create(['item_id' => $s->item_id, 'batch_id' => $s->batch_id, 'expected' => $s->quantity]);
            }
            $this->audit->logTenant('inventory.count_started', 'inventory_count', $count->id, null, ['location_id' => $loc->id, 'lines' => $rows->count()]);
            return $count;
        });
    }

    /** @param array<int,int|null> $counted line id => counted quantity */
    public function submitCount(User $user, InventoryCount $count, array $counted): InventoryCount
    {
        $this->require($user, 'inventory.count');
        $this->requireLocation($user, $count->location);
        if ($count->status !== 'open') throw new InventoryException('This stock take is not open.');
        $lines = $count->lines()->with(['batch', 'item'])->get();
        $value = 0;
        $controlledVariance = false;
        foreach ($lines as $line) {
            $v = $counted[$line->id] ?? null;
            if ($v === null || $v === '' || !is_numeric($v) || (int) $v < 0) {
                throw new InventoryException("Enter a count for {$line->item->name} (lot {$line->batch->lot_number}).");
            }
            $line->update(['counted' => (int) $v]);
            $diff = (int) $v - $line->expected;
            $value += abs($diff) * (int) $line->batch->unit_cost;
            if ($diff !== 0 && $line->item->is_controlled) $controlledVariance = true;
        }
        $count->update(['status' => 'submitted', 'submitted_by' => $user->id, 'submitted_at' => now(), 'variance_value' => $value]);
        $this->audit->logTenant('inventory.count_submitted', 'inventory_count', $count->id, null, ['variance_value' => $value]);

        $noVariance = $lines->every(fn ($l) => (int) $l->fresh()->counted === $l->expected);
        if ($noVariance || ($user->hasPermission('inventory.manage') && !$controlledVariance && $value <= $this->approvalLimit())) {
            $this->postCount($count->fresh(), $user);
        }
        return $count->fresh();
    }

    public function approveCount(User $user, InventoryCount $count): void
    {
        $this->require($user, 'inventory.manage');
        if ($count->status !== 'submitted') throw new InventoryException('This stock take is not waiting for approval.');
        if ((int) $count->submitted_by === (int) $user->id) throw new InventoryException('Someone else must approve a stock take you counted.');
        $hasControlled = $count->lines()->whereHas('item', fn ($q) => $q->where('is_controlled', true))->exists();
        if ($hasControlled && !$user->hasPermission('inventory.controlled')) throw new InventoryException('This count includes controlled drugs; it needs controlled-drug access to approve.');
        $this->postCount($count, $user);
    }

    public function cancelCount(User $user, InventoryCount $count): void
    {
        $this->require($user, 'inventory.count');
        if (!in_array($count->status, ['open', 'submitted'], true)) throw new InventoryException('This stock take is already closed.');
        $count->update(['status' => 'cancelled']);
        $this->audit->logTenant('inventory.count_cancelled', 'inventory_count', $count->id);
    }

    /** Apply each line's variance (counted − expected) to the stock as it is now. */
    private function postCount(InventoryCount $count, User $approver): void
    {
        DB::connection('tenant')->transaction(function () use ($count, $approver) {
            $group = (string) Str::uuid();
            $submitter = User::on('tenant')->find($count->submitted_by) ?? $approver;
            foreach ($count->lines()->with('batch')->get() as $line) {
                $diff = (int) $line->counted - $line->expected;
                if ($diff === 0) continue;
                $this->post($line->batch, $count->location, $diff, 'count', $submitter, [
                    'group' => $group, 'reason' => 'Stock take #' . $count->id . ($line->note ? " · {$line->note}" : ''),
                    'ref_type' => 'count', 'ref_id' => $count->id, 'approved_by' => $approver->id,
                ]);
            }
            $count->update(['status' => 'approved', 'approved_by' => $approver->id, 'approved_at' => now()]);
        });
        $this->audit->logTenant('inventory.count_approved', 'inventory_count', $count->id, null, ['variance_value' => $count->variance_value]);
    }
}
