<?php

namespace App\Livewire\Tenant\Billing;

use App\Billing\ChargeException;
use App\Billing\ChargeService;
use App\Models\Tenant\Encounter;
use App\Models\Tenant\EncounterCharge;
use App\Models\Tenant\Service;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The visit charge sheet, shown to doctors and nurses during a visit. Staff search the price
 * list, set a quantity, tick add-ons (e.g. vitamins and pain relief added to an IV), or add
 * further items to something already given. Everything here reaches the bill at checkout.
 */
class VisitCharges extends Component
{
    #[Locked] public int $encounterId;
    #[Locked] public string $source = 'manual';   // doctor | nurse — who is using the sheet
    #[Locked] public bool $compact = false;

    public string $search = '';
    public ?int $pickedId = null;
    public int $quantity = 1;
    public array $addonQty = [];          // [serviceId => quantity] add-ons ticked for the picked item
    public ?int $parentId = null;         // adding to an existing charge
    public string $notes = '';

    public ?int $voidingId = null;
    public string $voidReason = '';
    public string $error = '';
    public string $notice = '';

    public function mount(int $encounterId, string $source = 'manual', bool $compact = false): void
    {
        $u = Auth::guard('tenant')->user();
        abort_unless($u && (ChargeService::canCharge($u) || $u->hasPermission('billing.view')), 403);
        $this->encounterId = Encounter::findOrFail($encounterId)->id;
        $this->source = in_array($source, ['doctor', 'nurse', 'billing'], true) ? $source : 'manual';
        $this->compact = $compact;
    }

    private function user()
    {
        return Auth::guard('tenant')->user();
    }

    public function pick(int $serviceId): void
    {
        $svc = Service::where('is_active', true)->find($serviceId);
        if (!$svc) return;
        $this->pickedId = $svc->id;
        $this->quantity = 1;
        $this->search = '';
        $this->error = '';
        // Pre-tick add-ons that are always included.
        $this->addonQty = [];
        if (!$this->parentId) {
            foreach ($svc->addons as $a) if ($a->auto_add) $this->addonQty[$a->addon_service_id] = max(1, $a->default_quantity);
        }
    }

    public function toggleAddon(int $serviceId): void
    {
        if (isset($this->addonQty[$serviceId])) {
            unset($this->addonQty[$serviceId]);
        } else {
            $def = \App\Models\Tenant\ServiceAddon::where('service_id', $this->pickedId)->where('addon_service_id', $serviceId)->value('default_quantity');
            $this->addonQty[$serviceId] = max(1, (int) $def);
        }
    }

    public function addTo(int $chargeId): void
    {
        $c = EncounterCharge::where('encounter_id', $this->encounterId)->whereNull('parent_id')->where('status', '!=', 'void')->find($chargeId);
        if (!$c) return;
        $this->cancel();
        $this->parentId = $c->id;
    }

    public function cancel(): void
    {
        $this->reset(['search', 'pickedId', 'quantity', 'addonQty', 'parentId', 'notes', 'error', 'voidingId', 'voidReason']);
    }

    public function save(): void
    {
        $this->error = '';
        if (!$this->pickedId) { $this->error = 'Choose an item from the price list.'; return; }
        try {
            $c = app(ChargeService::class)->add($this->user(), $this->encounterId, $this->pickedId, (int) $this->quantity, $this->source,
                $this->addonQty, $this->parentId, trim($this->notes) ?: null);
            $this->notice = "Charged: {$c->description}" . ($c->addons->count() ? ' with ' . $c->addons->count() . ' add-on' . ($c->addons->count() > 1 ? 's' : '') : '');
            $this->cancel();
            $this->dispatch('visit-charges-updated', encounterId: $this->encounterId);
        } catch (ChargeException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function setQty(int $chargeId, int $qty): void
    {
        $this->error = '';
        $this->owned($chargeId);
        try {
            app(ChargeService::class)->setQuantity($this->user(), $chargeId, $qty);
        } catch (ChargeException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function startVoid(int $chargeId): void
    {
        $this->owned($chargeId);
        $this->voidingId = $chargeId;
        $this->voidReason = '';
        $this->error = '';
    }

    public function confirmVoid(): void
    {
        if (!$this->voidingId) return;
        $this->owned($this->voidingId);
        try {
            app(ChargeService::class)->void($this->user(), $this->voidingId, $this->voidReason);
            $this->voidingId = null;
            $this->voidReason = '';
            $this->notice = 'Charge removed.';
        } catch (ChargeException $e) {
            $this->error = $e->getMessage();
        }
    }

    /** The charge must belong to this visit. */
    private function owned(int $chargeId): void
    {
        abort_unless(EncounterCharge::where('encounter_id', $this->encounterId)->whereKey($chargeId)->exists(), 404);
    }

    #[On('visit-charges-refresh')]
    public function refreshSheet(): void {}

    public function render(ChargeService $charges)
    {
        $results = collect();
        if (mb_strlen(trim($this->search)) >= 1 && !$this->pickedId) {
            $q = trim($this->search);
            $results = Service::where('is_active', true)
                ->where(fn ($w) => $w->where('name', 'like', "%$q%")->orWhere('code', 'like', "$q%"))
                ->orderByRaw('CASE WHEN name LIKE ? THEN 0 ELSE 1 END', ["$q%"])->orderBy('name')->limit(12)->get();
        }
        $picked = $this->pickedId ? Service::with(['addons.addon'])->find($this->pickedId) : null;
        $parent = $this->parentId ? EncounterCharge::with('service.addons.addon')->find($this->parentId) : null;
        $sheet = $charges->sheet($this->encounterId);
        $total = 0;
        foreach ($sheet as $c) {
            $total += $c->lineTotal();
            foreach ($c->addons as $a) $total += $a->lineTotal();
        }

        return view('livewire.tenant.billing.visit-charges', [
            'results' => $results, 'picked' => $picked, 'parent' => $parent, 'sheet' => $sheet, 'total' => $total,
            'me' => $this->user(), 'canBill' => $this->user()->hasPermission('billing.create'),
            'canCharge' => ChargeService::canCharge($this->user()),
        ]);
    }
}
