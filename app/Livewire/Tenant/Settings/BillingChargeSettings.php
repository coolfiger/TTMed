<?php

namespace App\Livewire\Tenant\Settings;

use App\Billing\ChargeService;
use App\Models\Tenant\NursingProcedure;
use App\Models\Tenant\Service;
use App\Services\AuditService;
use App\Services\CentreSettingsService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Settings → Automatic charges: which price-list item is charged when a procedure is recorded. */
#[Layout('layouts.app-workspace')]
class BillingChargeSettings extends Component
{
    public array $map = [];   // [procedure type => service id or '']
    public string $saved = '';

    public function mount(CentreSettingsService $s): void
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('settings.manage'), 403);
        foreach (array_keys(NursingProcedure::TYPES) as $t) {
            $v = (int) $s->get(ChargeService::procedureSettingKey($t), 0);
            $this->map[$t] = $v ? (string) $v : '';
        }
    }

    public function save(CentreSettingsService $s, AuditService $audit): void
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('settings.manage'), 403);
        $this->saved = '';
        $valid = Service::pluck('id')->map(fn ($i) => (string) $i)->all();
        $before = $after = [];
        foreach (array_keys(NursingProcedure::TYPES) as $t) {
            $v = (string) ($this->map[$t] ?? '');
            if ($v !== '' && !in_array($v, $valid, true)) { $this->addError("map.$t", 'Choose an item from the price list.'); return; }
            $key = ChargeService::procedureSettingKey($t);
            $before[$t] = (int) $s->get($key, 0);
            $after[$t] = (int) $v;
            if ($before[$t] !== $after[$t]) $s->set($key, (string) $after[$t], 'integer');
        }
        if ($before !== $after) {
            $audit->logTenant('settings.updated', 'Setting', null, ['procedure_charges' => $before], ['procedure_charges' => $after], 'Automatic procedure charges updated');
        }
        $this->saved = 'Saved.';
    }

    /** Add the example IV therapy / injection items and add-ons (skips codes that already exist). */
    public function loadExamples(AuditService $audit, CentreSettingsService $s): void
    {
        $u = Auth::guard('tenant')->user();
        abort_unless($u?->hasPermission('settings.manage') && $u->hasPermission('services.manage'), 403);
        $before = Service::count();
        \App\Billing\StarterPriceList::install();
        $added = Service::count() - $before;
        $audit->logTenant('services.examples_loaded', 'Service', null, null, ['items_added' => $added], "Example treatment items loaded ($added new)");
        $this->mount($s);
        $this->saved = $added ? "$added example items added. Set your own prices under Billing → Services." : 'The example items are already on your price list.';
    }

    public function render()
    {
        return view('livewire.tenant.settings.billing-charge-settings', [
            'types' => NursingProcedure::TYPES,
            'services' => Service::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'price']),
        ]);
    }
}
