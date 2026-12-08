<?php

namespace App\Livewire\Tenant\Settings;

use App\Inventory\InventorySettings;
use App\Services\AuditService;
use App\Services\CentreSettingsService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Settings → Inventory & Purchasing: limits, alert thresholds, VAT and purchase-order wording. */
#[Layout('layouts.app-workspace')]
class InventoryPurchasingSettings extends Component
{
    public array $f = [];
    public string $saved = '';

    public function mount(InventorySettings $s): void
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('settings.manage'), 403);
        $this->f = [
            'inv_limit' => number_format($s->get('inventory.approval_limit') / 100, 2, '.', ''),
            'slow_days' => $s->get('inventory.slow_moving_days'),
            'dead_days' => $s->get('inventory.dead_stock_days'),
            'overstock_months' => $s->get('inventory.overstock_months'),
            'expiry_warn' => $s->get('inventory.default_expiry_warn_days'),
            'po_limit' => number_format($s->get('purchasing.approval_limit') / 100, 2, '.', ''),
            'vat_standard' => (string) $s->get('purchasing.vat_standard'),
            'vat_medicine' => (string) $s->get('purchasing.vat_medicine'),
            'po_prefix' => $s->get('purchasing.po_prefix'),
            'supplier_prefix' => $s->get('purchasing.supplier_prefix'),
            'po_footer' => $s->get('purchasing.po_footer'),
        ];
    }

    public function save(CentreSettingsService $settings, AuditService $audit): void
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('settings.manage'), 403);
        $this->saved = '';
        $this->f['po_prefix'] = strtoupper(trim((string) $this->f['po_prefix']));
        $this->f['supplier_prefix'] = strtoupper(trim((string) ($this->f['supplier_prefix'] ?? '')));
        $this->validate([
            'f.inv_limit' => 'required|numeric|min:0|max:1000000',
            'f.slow_days' => 'required|integer|min:14|max:730',
            'f.dead_days' => 'required|integer|min:30|max:1460|gt:f.slow_days',
            'f.overstock_months' => 'required|integer|min:1|max:60',
            'f.expiry_warn' => 'required|integer|min:7|max:730',
            'f.po_limit' => 'required|numeric|min:0|max:100000000',
            'f.vat_standard' => 'required|numeric|min:0|max:50',
            'f.vat_medicine' => 'required|numeric|min:0|max:50',
            'f.po_prefix' => 'required|string|max:8|regex:/^[A-Z0-9]+$/',
            'f.supplier_prefix' => 'required|string|max:8|regex:/^[A-Z0-9]+$/',
            'f.po_footer' => 'nullable|string|max:600',
        ], ['f.dead_days.gt' => 'Dead stock must be longer than slow-moving.', 'f.po_prefix.regex' => 'Use letters and numbers only.', 'f.supplier_prefix.regex' => 'Use letters and numbers only.'], [
            'f.inv_limit' => 'inventory approval limit', 'f.po_limit' => 'purchase order approval limit', 'f.slow_days' => 'slow-moving days',
            'f.dead_days' => 'dead stock days', 'f.overstock_months' => 'overstock months', 'f.expiry_warn' => 'expiry warning',
            'f.vat_standard' => 'standard VAT rate', 'f.vat_medicine' => 'medicine VAT rate', 'f.po_prefix' => 'PO prefix', 'f.supplier_prefix' => 'supplier number prefix',
        ]);
        $map = [
            'inventory.approval_limit' => [(int) round((float) $this->f['inv_limit'] * 100), 'integer'],
            'inventory.slow_moving_days' => [(int) $this->f['slow_days'], 'integer'],
            'inventory.dead_stock_days' => [(int) $this->f['dead_days'], 'integer'],
            'inventory.overstock_months' => [(int) $this->f['overstock_months'], 'integer'],
            'inventory.default_expiry_warn_days' => [(int) $this->f['expiry_warn'], 'integer'],
            'purchasing.approval_limit' => [(int) round((float) $this->f['po_limit'] * 100), 'integer'],
            'purchasing.vat_standard' => [round((float) $this->f['vat_standard'], 2), 'string'],
            'purchasing.vat_medicine' => [round((float) $this->f['vat_medicine'], 2), 'string'],
            'purchasing.po_prefix' => [$this->f['po_prefix'], 'string'],
            'purchasing.supplier_prefix' => [$this->f['supplier_prefix'], 'string'],
            'purchasing.po_footer' => [trim((string) $this->f['po_footer']), 'string'],
        ];
        $before = [];
        $s = app(InventorySettings::class);
        foreach ($map as $key => [$value, $type]) {
            $before[$key] = $s->get($key);
            $settings->set($key, (string) $value, $type);
        }
        $after = array_map(fn ($v) => $v[0], $map);
        $changed = array_filter($after, fn ($v, $k) => (string) $v !== (string) $before[$k], ARRAY_FILTER_USE_BOTH);
        $audit->logTenant('settings.inventory_purchasing_updated', null, null, array_intersect_key($before, $changed), $changed);
        $this->saved = 'Settings saved.';
    }

    public function render()
    {
        $access = app(\App\Access\AccessService::class);
        return view('livewire.tenant.settings.inventory-purchasing-settings', [
            'approvers' => [
                'purchasing.approve' => ['Approve purchase orders', $access->holders('purchasing.approve')],
                'inventory.manage'   => ['Approve stock adjustments', $access->holders('inventory.manage')],
            ],
            'canManageUsers' => $access->canManageUsers(Auth::guard('tenant')->user()),
        ]);
    }
}
