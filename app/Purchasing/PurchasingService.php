<?php

namespace App\Purchasing;

use App\Inventory\InventoryException;
use App\Inventory\StockService;
use App\Models\Tenant\InventoryItem;
use App\Models\Tenant\InventoryLocation;
use App\Models\Tenant\InventoryReceipt;
use App\Models\Tenant\InventorySupplier;
use App\Models\Tenant\PurchaseOrder;
use App\Models\Tenant\PurchaseOrderEvent;
use App\Models\Tenant\User;
use App\Services\AuditService;
use App\Services\CentreSettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Purchase order lifecycle:
 *   draft ─submit→ approved (within the approval limit) or pending_approval ─approve→ approved
 *         pending_approval ─reject→ draft
 *   approved ─mark ordered→ ordered ─receive→ partially_received ─receive→ received
 *   partially_received ─close short→ closed       draft…ordered (nothing received) ─cancel→ cancelled
 *
 * Rules: only drafts can be edited; someone other than the submitter approves; nothing can be
 * received beyond what is outstanding; received stock goes through StockService (batches,
 * expiry, movement ledger). Every step is written to purchase_order_events and the audit log.
 */
class PurchasingService
{

    public function __construct(private StockService $stock, private AuditService $audit, private CentreSettingsService $settings) {}

    public function require(User $user, string $perm): void
    {
        if (!$user->hasPermission($perm)) throw new PurchasingException('You do not have permission to do this.');
    }

    public function approvalLimit(): int
    {
        return app(\App\Inventory\InventorySettings::class)->get('purchasing.approval_limit');
    }

    // ── Create / edit ───────────────────────────────────────────────────

    /**
     * @param array $header supplier_id, location_id, order_date, expected_date, supplier_reference, notes, internal_notes, shipping (cents)
     * @param array $lines  item_id, order_unit (unit|pack), quantity (in order_unit), unit_cost (cents per order_unit), vat_rate
     */
    public function save(User $user, ?PurchaseOrder $po, array $header, array $lines): PurchaseOrder
    {
        $this->require($user, 'purchasing.create');
        if ($po && !$po->isEditable()) throw new PurchasingException('Only draft orders can be changed.');

        $supplier = InventorySupplier::on('tenant')->where('is_active', true)->find($header['supplier_id'] ?? 0)
            ?? throw new PurchasingException('Choose an active supplier.');
        $loc = InventoryLocation::on('tenant')->where('is_active', true)->find($header['location_id'] ?? 0)
            ?? throw new PurchasingException('Choose where the delivery goes.');
        $orderDate = $this->date($header['order_date'] ?? null) ?? today()->toDateString();
        $expected = $this->date($header['expected_date'] ?? null);
        if ($expected && $expected < $orderDate) throw new PurchasingException('The expected delivery date is before the order date.');
        $shipping = max(0, (int) ($header['shipping'] ?? 0));

        $clean = [];
        foreach (array_values($lines) as $i => $l) {
            $n = $i + 1;
            $item = InventoryItem::on('tenant')->where('is_active', true)->find($l['item_id'] ?? 0) ?? throw new PurchasingException("Line {$n}: choose an item.");
            $unit = ($l['order_unit'] ?? 'unit') === 'pack' && $item->pack_size > 1 ? 'pack' : 'unit';
            $mult = $unit === 'pack' ? (int) $item->pack_size : 1;
            $qty = (int) ($l['quantity'] ?? 0);
            if ($qty <= 0 || $qty > 1000000) throw new PurchasingException("Line {$n} ({$item->name}): enter a quantity.");
            $cost = (int) ($l['unit_cost'] ?? -1);
            if ($cost < 0) throw new PurchasingException("Line {$n} ({$item->name}): enter a price.");
            $vat = (float) ($l['vat_rate'] ?? 0);
            $rates = app(\App\Inventory\InventorySettings::class)->vatRates();
            if (!in_array($vat, $rates, true)) throw new PurchasingException("Line {$n}: VAT must be one of " . implode('%, ', $rates) . '%.');
            $baseQty = $qty * $mult;
            $baseCost = (int) round($cost / $mult);   // stored per base unit
            $clean[] = ['item_id' => $item->id, 'description' => mb_substr($item->displayName(), 0, 255), 'order_unit' => $unit, 'unit_label' => $item->unit,
                'pack_size' => $mult, 'quantity' => $baseQty, 'unit_cost' => $baseCost, 'vat_rate' => $vat,
                'line_total' => $qty * $cost, 'sort_order' => $i];
        }
        if (!$clean) throw new PurchasingException('Add at least one item.');

        return DB::connection('tenant')->transaction(function () use ($user, $po, $supplier, $loc, $orderDate, $expected, $header, $shipping, $clean) {
            $new = !$po;
            $po ??= new PurchaseOrder(['po_number' => $this->nextNumber(), 'status' => 'draft', 'created_by' => $user->id]);
            $po->setConnection('tenant');
            $po->fill([
                'supplier_id' => $supplier->id, 'branch_id' => $loc->branch_id, 'location_id' => $loc->id,
                'order_date' => $orderDate, 'expected_date' => $expected,
                'supplier_reference' => $this->str($header['supplier_reference'] ?? null, 60),
                'notes' => $this->str($header['notes'] ?? null, 1000), 'internal_notes' => $this->str($header['internal_notes'] ?? null, 1000),
                'shipping' => $shipping,
            ])->save();
            $po->lines()->delete();
            foreach ($clean as $l) $po->lines()->create($l);
            $this->recalc($po);
            $this->event($po, $user, $new ? 'created' : 'edited', null, null, null, ['lines' => count($clean), 'total' => $po->total]);
            return $po->fresh('lines');
        });
    }

    private function recalc(PurchaseOrder $po): void
    {
        $lines = $po->lines()->get();
        $sub = (int) $lines->sum('line_total');
        $vat = (int) $lines->sum(fn ($l) => round($l->line_total * $l->vat_rate / 100));
        $po->update(['subtotal' => $sub, 'vat_total' => $vat, 'total' => $sub + $vat + (int) $po->shipping]);
    }

    public function nextNumber(): string
    {
        return DB::connection('tenant')->transaction(function () {
            $db = DB::connection('tenant');
            $seq = $db->table('purchase_order_sequences')->lockForUpdate()->first();
            $prefix = app(\App\Inventory\InventorySettings::class)->get('purchasing.po_prefix');
            if (!$seq) {
                $db->table('purchase_order_sequences')->insert(['prefix' => $prefix, 'last_number' => 1, 'created_at' => now(), 'updated_at' => now()]);
                return $prefix . '-000001';
            }
            $next = $seq->last_number + 1;
            $db->table('purchase_order_sequences')->where('id', $seq->id)->update(['last_number' => $next, 'prefix' => $prefix, 'updated_at' => now()]);
            return $prefix . '-' . str_pad((string) $next, 6, '0', STR_PAD_LEFT);
        });
    }

    // ── Workflow ────────────────────────────────────────────────────────

    public function submit(User $user, PurchaseOrder $po): PurchaseOrder
    {
        $this->require($user, 'purchasing.create');
        $this->expect($po, ['draft']);
        if (!$po->lines()->exists()) throw new PurchasingException('Add at least one item before submitting.');
        $auto = $po->total <= $this->approvalLimit();
        $to = $auto ? 'approved' : 'pending_approval';
        $po->update(['status' => $to, 'submitted_by' => $user->id, 'submitted_at' => now()]
            + ($auto ? ['approved_by' => null, 'approved_at' => now()] : []));
        $this->event($po, $user, 'submitted', 'draft', $to, $auto ? 'Within the approval limit: approved automatically' : 'Sent for approval');
        return $po;
    }

    public function approve(User $user, PurchaseOrder $po, ?string $note = null): PurchaseOrder
    {
        $this->require($user, 'purchasing.approve');
        $this->expect($po, ['pending_approval']);
        if ((int) $po->submitted_by === (int) $user->id || (int) $po->created_by === (int) $user->id) {
            throw new PurchasingException('Someone other than the person who raised this order must approve it.');
        }
        $po->update(['status' => 'approved', 'approved_by' => $user->id, 'approved_at' => now()]);
        $this->event($po, $user, 'approved', 'pending_approval', 'approved', $note);
        return $po;
    }

    public function reject(User $user, PurchaseOrder $po, string $note): PurchaseOrder
    {
        $this->require($user, 'purchasing.approve');
        $this->expect($po, ['pending_approval']);
        if (trim($note) === '') throw new PurchasingException('Say why the order is being sent back.');
        $po->update(['status' => 'draft', 'submitted_by' => null, 'submitted_at' => null]);
        $this->event($po, $user, 'rejected', 'pending_approval', 'draft', $note);
        return $po;
    }

    public function markOrdered(User $user, PurchaseOrder $po, ?string $note = null): PurchaseOrder
    {
        $this->require($user, 'purchasing.create');
        $this->expect($po, ['approved']);
        $po->update(['status' => 'ordered', 'ordered_by' => $user->id, 'ordered_at' => now()]);
        $this->event($po, $user, 'ordered', 'approved', 'ordered', $note ?: 'Sent to supplier');
        return $po;
    }

    public function cancel(User $user, PurchaseOrder $po, string $reason): PurchaseOrder
    {
        $this->require($user, 'purchasing.create');
        $this->expect($po, ['draft', 'pending_approval', 'approved', 'ordered']);
        if (trim($reason) === '') throw new PurchasingException('Give a reason for cancelling.');
        if ($po->lines()->where('quantity_received', '>', 0)->exists()) throw new PurchasingException('Stock has been received on this order. Close it short instead.');
        $from = $po->status;
        $po->update(['status' => 'cancelled', 'closed_by' => $user->id, 'closed_at' => now(), 'close_reason' => mb_substr($reason, 0, 255)]);
        $this->event($po, $user, 'cancelled', $from, 'cancelled', $reason);
        return $po;
    }

    /** Stop waiting for the rest of a part-delivered order. */
    public function closeShort(User $user, PurchaseOrder $po, string $reason): PurchaseOrder
    {
        $this->require($user, 'purchasing.create');
        $this->expect($po, ['partially_received', 'ordered', 'approved']);
        if (trim($reason) === '') throw new PurchasingException('Give a reason for closing the order.');
        if (!$po->lines()->where('quantity_received', '>', 0)->exists()) throw new PurchasingException('Nothing has been received. Cancel the order instead.');
        DB::connection('tenant')->transaction(function () use ($user, $po, $reason) {
            $short = [];
            foreach ($po->lines()->get() as $l) {
                if ($o = $l->outstanding()) { $l->update(['quantity_cancelled' => $l->quantity_cancelled + $o]); $short[$l->description] = $o; }
            }
            $from = $po->status;
            $po->update(['status' => 'closed', 'closed_by' => $user->id, 'closed_at' => now(), 'close_reason' => mb_substr($reason, 0, 255)]);
            $this->event($po, $user, 'closed_short', $from, 'closed', $reason, ['not_delivered' => $short]);
        });
        return $po;
    }

    // ── Receiving ───────────────────────────────────────────────────────

    /**
     * Receive a delivery against the order. A line can arrive in several lots: pass one entry per lot.
     * @param array $entries po_line_id, quantity (base units), lot_number, expiry_date, unit_cost (cents per base unit, optional), note
     * @param array $header  received_on, supplier_invoice_number, supplier_invoice_total (cents), notes, location_id (optional override)
     */
    public function receive(User $user, PurchaseOrder $po, array $entries, array $header = []): InventoryReceipt
    {
        $this->require($user, 'purchasing.receive');
        if (!$po->isReceivable()) throw new PurchasingException('This order is not open for receiving (' . (PurchaseOrder::STATUSES[$po->status] ?? $po->status) . ').');
        $entries = array_values(array_filter($entries, fn ($e) => (int) ($e['quantity'] ?? 0) > 0));
        if (!$entries) throw new PurchasingException('Enter the quantity received for at least one line.');

        $lines = $po->lines()->get()->keyBy('id');
        $loc = isset($header['location_id']) && $header['location_id']
            ? InventoryLocation::on('tenant')->where('is_active', true)->find($header['location_id']) ?? throw new PurchasingException('Choose where the stock goes.')
            : $po->location;
        $receivedOn = $this->date($header['received_on'] ?? null) ?? today()->toDateString();
        if ($receivedOn > today()->toDateString()) throw new PurchasingException('The received date can\'t be in the future.');

        $perLine = [];
        $stockLines = [];
        $variances = [];
        foreach ($entries as $i => $e) {
            $line = $lines[$e['po_line_id'] ?? 0] ?? throw new PurchasingException('Line ' . ($i + 1) . ' is not on this order.');
            $qty = (int) $e['quantity'];
            $perLine[$line->id] = ($perLine[$line->id] ?? 0) + $qty;
            if ($perLine[$line->id] > $line->outstanding()) {
                throw new PurchasingException("{$line->description}: only {$line->outstanding()} still due. Check the quantity, or receive the extra as a separate delivery.");
            }
            $cost = isset($e['unit_cost']) && $e['unit_cost'] !== '' && $e['unit_cost'] !== null ? max(0, (int) $e['unit_cost']) : (int) $line->unit_cost;
            if ($cost !== (int) $line->unit_cost) $variances[$line->description] = ['ordered' => (int) $line->unit_cost, 'invoiced' => $cost];
            $stockLines[] = ['item_id' => $line->item_id, 'quantity' => $qty, 'lot_number' => (string) ($e['lot_number'] ?? ''),
                'expiry_date' => $e['expiry_date'] ?? null, 'unit_cost' => $cost, 'po_line_id' => $line->id, 'note' => $e['note'] ?? null];
        }

        return DB::connection('tenant')->transaction(function () use ($user, $po, $loc, $stockLines, $perLine, $header, $receivedOn, $variances) {
            try {
                $receipt = $this->stock->receive($user, $loc, $stockLines, [
                    'supplier_id' => $po->supplier_id, 'invoice_number' => $header['supplier_invoice_number'] ?? null,
                    'supplier_invoice_number' => $this->str($header['supplier_invoice_number'] ?? null, 60),
                    'supplier_invoice_total' => isset($header['supplier_invoice_total']) && $header['supplier_invoice_total'] !== null ? (int) $header['supplier_invoice_total'] : null,
                    'received_on' => $receivedOn, 'notes' => $this->str($header['notes'] ?? null, 500), 'source' => 'order',
                    'purchase_order_id' => $po->id, 'reason' => $po->po_number,
                ]);
            } catch (InventoryException $e) {
                throw new PurchasingException($e->getMessage());
            }
            foreach ($perLine as $lineId => $q) {
                $po->lines()->whereKey($lineId)->increment('quantity_received', $q);
            }
            $from = $po->status;
            $open = $po->lines()->get()->sum(fn ($l) => $l->outstanding());
            $to = $open > 0 ? 'partially_received' : 'received';
            $po->update(['status' => $to] + ($to === 'received' ? ['received_at' => now()] : []));
            $this->event($po, $user, 'received', $from, $to, 'Receipt #' . $receipt->id . ($receipt->supplier_invoice_number ? ' · invoice ' . $receipt->supplier_invoice_number : ''),
                ['receipt_id' => $receipt->id, 'lines' => count($stockLines), 'value' => (int) $receipt->total_cost] + ($variances ? ['price_changes' => $variances] : []));
            return $receipt;
        });
    }

    // ── Helpers ─────────────────────────────────────────────────────────

    private function expect(PurchaseOrder $po, array $statuses): void
    {
        if (!in_array($po->status, $statuses, true)) {
            throw new PurchasingException('This order is ' . strtolower(PurchaseOrder::STATUSES[$po->status] ?? $po->status) . ', so that can\'t be done now.');
        }
    }

    private function event(PurchaseOrder $po, User $user, string $action, ?string $from, ?string $to, ?string $note = null, array $meta = []): void
    {
        PurchaseOrderEvent::on('tenant')->create(['purchase_order_id' => $po->id, 'action' => $action, 'from_status' => $from, 'to_status' => $to,
            'note' => $note ? mb_substr($note, 0, 500) : null, 'meta' => $meta ?: null, 'user_id' => $user->id, 'created_at' => now()]);
        $this->audit->logTenant('purchasing.' . $action, 'purchase_order', $po->id, $from ? ['status' => $from] : null,
            array_filter(['status' => $to, 'po_number' => $po->po_number, 'note' => $note] + $meta, fn ($v) => $v !== null));
    }

    private function date(?string $v): ?string
    {
        if (!$v) return null;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) throw new PurchasingException("'{$v}' is not a valid date.");
        return CarbonImmutable::createFromFormat('Y-m-d', $v)->toDateString();
    }

    private function str(?string $v, int $max): ?string
    {
        $v = trim((string) $v);
        return $v === '' ? null : mb_substr($v, 0, $max);
    }
}
