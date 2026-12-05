<?php

namespace App\Livewire\Tenant\Inventory;

use App\Livewire\Tenant\Inventory\Concerns\InventoryContext;
use App\Models\Tenant\InventoryMovement;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class MovementLog extends Component
{
    use InventoryContext, WithPagination;

    public int $branchId = 0;
    #[Url(as: 'mtype')] public string $type = '';
    #[Url(as: 'mq')] public string $search = '';
    #[Url(as: 'from')] public string $from = '';
    #[Url(as: 'to')] public string $to = '';

    public function mount(int $branchId = 0): void
    {
        $this->user();
        $this->branchId = $branchId;
        $this->from = $this->from ?: now()->subDays(30)->toDateString();
        $this->to = $this->to ?: today()->toDateString();
    }

    public function updating(): void { $this->resetPage(); }

    public function render()
    {
        $valid = fn ($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : null;
        $rows = InventoryMovement::on('tenant')->with(['item:id,name,unit', 'batch:id,lot_number,expiry_date', 'location:id,name', 'performer:id,name'])
            ->when($this->branchId, fn ($q) => $q->where('branch_id', $this->branchId))
            ->when(isset(InventoryMovement::TYPES[$this->type]), fn ($q) => $q->where('type', $this->type))
            ->when(trim($this->search) !== '', fn ($q) => $q->whereHas('item', fn ($q) => $q->where('name', 'like', '%' . trim($this->search) . '%')->orWhere('code', 'like', '%' . trim($this->search) . '%')))
            ->when($valid($this->from), fn ($q, $d) => $q->where('created_at', '>=', $d . ' 00:00:00'))
            ->when($valid($this->to), fn ($q, $d) => $q->where('created_at', '<=', $d . ' 23:59:59'))
            ->orderByDesc('id')->paginate(50);
        return view('livewire.tenant.inventory.movement-log', ['rows' => $rows]);
    }
}
