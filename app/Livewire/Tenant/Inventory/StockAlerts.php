<?php

namespace App\Livewire\Tenant\Inventory;

use App\Inventory\InventoryAlerts;
use App\Livewire\Tenant\Inventory\Concerns\InventoryContext;
use Livewire\Component;

class StockAlerts extends Component
{
    use InventoryContext;

    public int $branchId = 0;

    public function mount(int $branchId = 0): void
    {
        $this->user();
        $this->branchId = $branchId;
    }

    public function render(InventoryAlerts $alerts)
    {
        return view('livewire.tenant.inventory.stock-alerts', [
            'a' => $alerts->compute($this->branchId ?: null),
            'canManage' => $this->can('inventory.manage'),
            'canCount' => $this->can('inventory.count'),
        ]);
    }
}
