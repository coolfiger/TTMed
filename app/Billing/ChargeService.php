<?php

namespace App\Billing;

use App\Models\Tenant\Encounter;
use App\Models\Tenant\EncounterCharge;
use App\Models\Tenant\Invoice;
use App\Models\Tenant\InvoiceItem;
use App\Models\Tenant\NursingProcedure;
use App\Models\Tenant\Service;
use App\Models\Tenant\User;
use App\Services\AuditService;
use App\Services\BillingService;
use App\Services\CentreSettingsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The visit charge sheet: everything given or done during a visit, captured by the doctor or
 * nurse as it happens, and carried onto the bill.
 *
 * How a charge reaches the bill:
 *  - While the visit's bill is still a draft, charges are copied onto it straight away.
 *  - At checkout, billVisit() makes sure every charge is on the bill and finalizes it.
 *  - A charge added after the bill was finalized is never written into that bill (finalized
 *    financial records are not modified); billVisit() puts it on a follow-up bill for the visit.
 *
 * Prices are copied from the price list when the charge is added, so later price changes do not
 * alter what a patient was charged. Every change is audited.
 */
class ChargeService
{
    public const MAX_QTY = 99;

    public function __construct(private AuditService $audit, private BillingService $billing, private CentreSettingsService $settings) {}

    public static function canCharge(?User $u): bool
    {
        return (bool) $u && collect(['encounters.edit', 'nursing.procedures', 'nursing.assess', 'billing.create'])->contains(fn ($p) => $u->hasPermission($p));
    }

    /**
     * Add a price-list item to a visit with its add-ons ([serviceId => quantity]). Pass null to take
     * the item's usual add-ons (those marked "usually included"); pass an array for exactly those.
     */
    public function add(User $user, int $encounterId, int $serviceId, int $quantity = 1, string $source = 'manual',
                        ?array $addons = null, ?int $parentId = null, ?string $notes = null, ?string $sourceType = null, ?int $sourceId = null): EncounterCharge
    {
        if (!self::canCharge($user)) throw new ChargeException('You do not have permission to add charges.');
        $enc = Encounter::findOrFail($encounterId);
        $svc = Service::where('is_active', true)->find($serviceId);
        if (!$svc) throw new ChargeException('That item is not on the price list (or has been switched off).');
        $quantity = $this->qty($quantity);
        $parent = null;
        if ($parentId) {
            $parent = EncounterCharge::where('encounter_id', $enc->id)->where('status', '!=', 'void')->find($parentId);
            if (!$parent) throw new ChargeException('The item this belongs to is no longer on the visit.');
            if ($parent->parent_id) $parent = $parent->parent; // add-ons hang off the top-level item
        }

        $charge = DB::connection('tenant')->transaction(function () use ($user, $enc, $svc, $quantity, $source, $addons, $parent, $notes, $sourceType, $sourceId) {
            $charge = $this->create($user, $enc, $svc, $quantity, $source, $parent?->id, $notes, $sourceType, $sourceId);
            if (!$parent) {
                $chosen = [];
                if ($addons === null) {
                    foreach ($svc->addons as $a) if ($a->auto_add) $chosen[$a->addon_service_id] = max(1, $a->default_quantity);
                } else {
                    foreach ($addons as $id => $q) if ((int) $q > 0) $chosen[(int) $id] = $this->qty((int) $q);
                }
                $allowed = $svc->addons()->pluck('addon_service_id')->all();
                foreach ($chosen as $id => $q) {
                    if (!in_array($id, $allowed, true)) continue; // only add-ons set up for this item
                    $a = Service::where('is_active', true)->find($id);
                    if ($a) $this->create($user, $enc, $a, $q, $source, $charge->id, null, null, null);
                }
            }
            return $charge;
        });

        $this->audit->logTenant('charge.added', 'Encounter', $enc->id, null, [
            'charge_id' => $charge->id, 'service' => $svc->code, 'description' => $charge->description, 'quantity' => $quantity,
            'unit_price' => $charge->unit_price, 'add_ons' => $charge->addons()->pluck('description')->all(), 'parent_id' => $charge->parent_id,
        ], "Charge added: {$charge->description}" . ($parent ? " (with {$parent->description})" : ''));

        $this->syncDraft($enc->id);
        return $charge->fresh(['addons']);
    }

    private function create(User $user, Encounter $enc, Service $svc, int $qty, string $source, ?int $parentId, ?string $notes, ?string $sourceType, ?int $sourceId): EncounterCharge
    {
        return EncounterCharge::create([
            'encounter_id' => $enc->id, 'patient_id' => $enc->patient_id, 'service_id' => $svc->id, 'parent_id' => $parentId,
            'description' => $svc->name, 'quantity' => $qty, 'unit_price' => (int) $svc->price,
            'tax_rate' => $svc->taxable ? (float) $svc->tax_rate : 0, 'source' => array_key_exists($source, EncounterCharge::SOURCES) ? $source : 'manual',
            'source_type' => $sourceType, 'source_id' => $sourceId, 'status' => 'pending', 'notes' => $notes ? mb_substr($notes, 0, 255) : null,
            'added_by' => $user->id,
        ]);
    }

    public function setQuantity(User $user, int $chargeId, int $quantity): EncounterCharge
    {
        if (!self::canCharge($user)) throw new ChargeException('You do not have permission to change charges.');
        $c = EncounterCharge::where('status', '!=', 'void')->findOrFail($chargeId);
        $quantity = $this->qty($quantity);
        if ($c->quantity === $quantity) return $c;
        $invoice = $this->lockedInvoice($c);
        $old = $c->quantity;
        DB::connection('tenant')->transaction(function () use ($c, $quantity, $invoice) {
            if ($c->invoice_item_id && $invoice) {
                $this->billing->removeItem($invoice, $c->invoice_item_id);
                $c->update(['quantity' => $quantity, 'status' => 'pending', 'invoice_id' => null, 'invoice_item_id' => null]);
            } else {
                $c->update(['quantity' => $quantity]);
            }
        });
        $this->audit->logTenant('charge.quantity_changed', 'Encounter', $c->encounter_id, ['quantity' => $old], ['charge_id' => $c->id, 'quantity' => $quantity],
            "{$c->description}: quantity {$old} → {$quantity}");
        $this->syncDraft($c->encounter_id);
        return $c->fresh();
    }

    /** Remove a charge (and its add-ons). Only while it is not on a finalized bill. */
    public function void(User $user, int $chargeId, string $reason): void
    {
        $c = EncounterCharge::where('status', '!=', 'void')->findOrFail($chargeId);
        $mine = (int) $c->added_by === (int) $user->id;
        if (!$user->hasPermission('billing.create') && !($mine && self::canCharge($user))) {
            throw new ChargeException('Only the person who added this charge, or billing staff, can remove it.');
        }
        $reason = trim($reason);
        if ($reason === '') throw new ChargeException('Give a reason for removing the charge.');
        $lines = collect([$c])->merge($c->addons()->where('status', '!=', 'void')->get());
        foreach ($lines as $l) $this->lockedInvoice($l);

        DB::connection('tenant')->transaction(function () use ($lines, $user, $reason) {
            foreach ($lines as $l) {
                if ($l->invoice_item_id && ($inv = Invoice::find($l->invoice_id)) && $inv->isDraft()) {
                    $this->billing->removeItem($inv, $l->invoice_item_id);
                }
                $l->update(['status' => 'void', 'voided_by' => $user->id, 'voided_at' => now(), 'void_reason' => mb_substr($reason, 0, 255),
                    'invoice_id' => null, 'invoice_item_id' => null]);
            }
        });
        $this->audit->logTenant('charge.removed', 'Encounter', $c->encounter_id,
            ['charge_id' => $c->id, 'description' => $c->description, 'quantity' => $c->quantity, 'unit_price' => $c->unit_price],
            ['reason' => $reason, 'lines' => $lines->count()], "Charge removed: {$c->description} ({$reason})");
    }

    /** A charge already on a finalized bill cannot be changed here. */
    private function lockedInvoice(EncounterCharge $c): ?Invoice
    {
        if (!$c->invoice_id) return null;
        $inv = Invoice::find($c->invoice_id);
        if ($inv && !$inv->isDraft()) {
            throw new ChargeException("{$c->description} is already on finalized bill {$inv->invoice_number}. Changes must be made by billing staff (cancel or credit the bill).");
        }
        return $inv;
    }

    private function qty(int $q): int
    {
        if ($q < 1) throw new ChargeException('Quantity must be at least 1.');
        if ($q > self::MAX_QTY) throw new ChargeException('Quantity is too high. Check the number.');
        return $q;
    }

    // ── Automatic charges ──────────────────────────────────────────────

    /** Settings key holding the price-list item charged when this kind of procedure is recorded. */
    public static function procedureSettingKey(string $type): string
    {
        return "billing.procedure_charge.$type";
    }

    /** Called when a doctor or nurse records a procedure: charge it if the centre has mapped that procedure type. */
    public function chargeForProcedure(User $user, NursingProcedure $proc): ?EncounterCharge
    {
        $serviceId = (int) $this->settings->get(self::procedureSettingKey($proc->procedure_type), 0);
        if (!$serviceId || !self::canCharge($user)) return null;
        if (EncounterCharge::where('source_type', 'nursing_procedure')->where('source_id', $proc->id)->exists()) return null;
        try {
            return $this->add($user, $proc->encounter_id, $serviceId, 1, 'procedure', null, null,
                $proc->procedure_name !== '' ? mb_substr($proc->procedure_name, 0, 255) : null, 'nursing_procedure', $proc->id);
        } catch (ChargeException) {
            return null; // mapped item switched off: the procedure is still recorded; staff add the charge by hand
        }
    }

    // ── Getting charges onto the bill ─────────────────────────────────

    /** Copy pending charges onto the visit's draft bill, if it has one. */
    public function syncDraft(int $encounterId): ?Invoice
    {
        $inv = Invoice::where('encounter_id', $encounterId)->where('status', 'draft')->latest('id')->first();
        if (!$inv) return null;
        $this->copyPending($encounterId, $inv);
        return $inv->fresh();
    }

    private function copyPending(int $encounterId, Invoice $inv): int
    {
        $pending = $this->pending($encounterId);
        $ids = $pending->pluck('id')->all();
        foreach ($pending as $c) {
            // An add-on sits under its parent on the bill; name the parent only when it was billed separately.
            $label = $c->parent_id
                ? '+ ' . $c->description . ($c->parent && !in_array($c->parent_id, $ids, true) ? " (with {$c->parent->description})" : '')
                : $c->description;
            $item = $this->billing->addItem($inv, $c->service_id, mb_substr($label, 0, 255), $c->quantity, $c->unit_price, (float) $c->tax_rate, 0);
            InvoiceItem::whereKey($item->id)->update(['encounter_charge_id' => $c->id]);
            $c->update(['status' => 'billed', 'invoice_id' => $inv->id, 'invoice_item_id' => $item->id]);
        }
        return $pending->count();
    }

    /** Pending charges, each parent followed by its add-ons. */
    public function pending(int $encounterId): Collection
    {
        $all = EncounterCharge::with('parent')->where('encounter_id', $encounterId)->where('status', 'pending')->orderBy('id')->get();
        $parents = $all->whereNull('parent_id');
        $out = collect();
        foreach ($parents as $p) {
            $out->push($p);
            foreach ($all->where('parent_id', $p->id) as $a) $out->push($a);
        }
        // Add-ons added later to a parent that is already billed.
        foreach ($all->whereNotNull('parent_id') as $a) if (!$out->contains('id', $a->id)) $out->push($a);
        return $out;
    }

    /**
     * Make sure everything charged for this visit is on a finalized bill, ready for payment.
     * Uses the visit's draft bill (creating one if needed); charges that arrive after the bill was
     * finalized go on a follow-up bill. Returns the visit's bills that still have a balance, oldest first.
     *
     * @param  int|null  $defaultServiceId  charged when the visit has no charges at all (e.g. the consultation fee)
     * @return Collection<int, Invoice>
     */
    public function billVisit(User $user, int $encounterId, ?int $defaultServiceId = null, bool $finalize = true): Collection
    {
        $enc = Encounter::findOrFail($encounterId);
        return DB::connection('tenant')->transaction(function () use ($user, $enc, $defaultServiceId, $finalize) {
            $hasAny = EncounterCharge::where('encounter_id', $enc->id)->where('status', '!=', 'void')->exists()
                || Invoice::where('encounter_id', $enc->id)->whereNotIn('status', ['cancelled'])->exists();
            if (!$hasAny && $defaultServiceId && Service::where('is_active', true)->whereKey($defaultServiceId)->exists()) {
                $this->create($user, $enc, Service::find($defaultServiceId), 1, 'billing', null, null, null, null);
            }

            $draft = Invoice::where('encounter_id', $enc->id)->where('status', 'draft')->latest('id')->first();
            if ($this->pending($enc->id)->isNotEmpty() && !$draft) {
                $draft = $this->billing->createInvoice(patientId: $enc->patient_id, branchId: $enc->branch_id, createdBy: $user->id, encounterId: $enc->id);
            }
            if ($draft) {
                $added = $this->copyPending($enc->id, $draft);
                $draft->refresh();
                if ($finalize && InvoiceItem::where('invoice_id', $draft->id)->exists()) {
                    $this->billing->finalizeInvoice($draft, $user->id);
                    if ($added) $this->audit->logTenant('charge.billed', 'Invoice', $draft->id, null, ['charges' => $added], "Visit charges put on bill {$draft->invoice_number}");
                }
            }
            return Invoice::where('encounter_id', $enc->id)->whereIn('status', ['finalized', 'partially_paid', 'draft'])
                ->orderBy('id')->get()->filter(fn ($i) => $i->isDraft() || $i->amount_due > 0)->values();
        });
    }

    /** The consultation fee charged when a visit reaches checkout with nothing on its charge sheet. */
    public static function defaultConsultationId(?string $visitType): ?int
    {
        $visitType = $visitType ?: 'walk_in';
        return Service::where('is_active', true)
            ->where(fn ($q) => $q->where('kind', 'consultation')->orWhere('name', 'like', '%consultation%'))
            ->orderByRaw("CASE WHEN name LIKE ? THEN 0 WHEN name LIKE '%general%' THEN 1 ELSE 2 END", ['%' . str_replace('_', ' ', $visitType) . '%'])
            ->orderBy('id')->value('id');
    }

    /** Charges for a visit (parents with add-ons), for display. */
    public function sheet(int $encounterId): Collection
    {
        return EncounterCharge::with(['addons' => fn ($q) => $q->where('status', '!=', 'void')->orderBy('id'), 'addons.addedBy', 'addedBy', 'invoice'])
            ->where('encounter_id', $encounterId)->whereNull('parent_id')->where('status', '!=', 'void')->orderBy('id')->get();
    }
}
