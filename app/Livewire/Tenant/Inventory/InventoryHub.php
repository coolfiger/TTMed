<?php

namespace App\Livewire\Tenant\Inventory;

use App\Inventory\InventoryAlerts;
use App\Models\Tenant\Branch;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Inventory section. Tabs are shown by access level:
 *   view   → Stock, Alerts, Movements
 *   count  → + Stock takes (and use / move / adjustment requests from Stock)
 *   manage → + Receive, Approvals, Setup
 */
#[Layout('layouts.app-workspace')]
class InventoryHub extends Component
{
    #[Url] public string $tab = 'stock';
    #[Url(as: 'branch')] public int $branchId = 0;

    public function mount(): void
    {
        $u = $this->user();
        abort_unless($u?->hasPermission('inventory.view'), 403);
        if (!isset($this->tabs()[$this->tab])) $this->tab = 'stock';
        if (!$this->branchId && !$u->hasPermission('inventory.manage') && $u->branch_id) $this->branchId = (int) $u->branch_id;
    }

    private function user() { return Auth::guard('tenant')->user(); }

    public function tabs(): array
    {
        $u = $this->user();
        $t = ['stock' => 'Stock', 'alerts' => 'Alerts'];
        if ($u->hasPermission('inventory.count')) $t['counts'] = 'Stock takes';
        if ($u->hasPermission('inventory.manage')) $t += ['receive' => 'Receive stock', 'approvals' => 'Approvals'];
        $t['movements'] = 'Movements';
        if ($u->hasPermission('inventory.manage')) $t['setup'] = 'Setup';
        return $t;
    }

    public function show(string $tab): void
    {
        if (isset($this->tabs()[$tab])) $this->tab = $tab;
    }

    public ?int $editItem = null;

    #[On('inventory-changed')]
    public function refresh(): void {}

    /** "Edit item" from the stock screen opens the item in Setup. */
    #[On('inventory-edit-item')]
    public function openEditor(int $id): void
    {
        if (!$this->user()->hasPermission('inventory.manage')) return;
        $this->editItem = $id;
        $this->tab = 'setup';
    }

    public function render(InventoryAlerts $alerts)
    {
        $a = $alerts->compute($this->branchId ?: null);
        $badges = [
            'alerts'    => count($a['expired']) + count($a['out']) + count($a['low']) + count($a['locLow']),
            'approvals' => $a['pendingAdj'] + $a['pendingCounts'],
        ];
        return view('livewire.tenant.inventory.inventory-hub', [
            'tabs'     => $this->tabs(),
            'badges'   => $badges,
            'branches' => Branch::on('tenant')->where('is_active', true)->orderByDesc('is_main')->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
