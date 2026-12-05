<?php

namespace App\Livewire\Tenant\Inventory;

use App\Inventory\StockService;
use App\Livewire\Tenant\Inventory\Concerns\InventoryContext;
use App\Models\Tenant\InventoryAdjustment;
use App\Models\Tenant\InventoryCount;
use Livewire\Component;

class InventoryApprovals extends Component
{
    use InventoryContext;

    public int $branchId = 0;
    public array $notes = [];

    public function mount(int $branchId = 0): void
    {
        abort_unless($this->user()->hasPermission('inventory.manage'), 403);
        $this->branchId = $branchId;
    }

    public function approve(int $id, StockService $svc): void
    {
        $adj = InventoryAdjustment::on('tenant')->with(['item', 'batch', 'location'])->findOrFail($id);
        $this->attempt(fn () => $svc->approveAdjustment($this->user(), $adj, $this->notes[$id] ?? null), 'Approved and applied.');
    }

    public function reject(int $id, StockService $svc): void
    {
        $adj = InventoryAdjustment::on('tenant')->with('item')->findOrFail($id);
        $this->attempt(fn () => $svc->rejectAdjustment($this->user(), $adj, (string) ($this->notes[$id] ?? '')), 'Rejected.');
    }

    public function approveCount(int $id, StockService $svc): void
    {
        $count = InventoryCount::on('tenant')->with('location')->findOrFail($id);
        $this->attempt(fn () => $svc->approveCount($this->user(), $count), 'Stock take approved; differences posted to stock.');
    }

    public function render()
    {
        $scope = fn ($q) => $q->when($this->branchId, fn ($q) => $q->whereHas('location', fn ($q) => $q->where('branch_id', $this->branchId)));
        return view('livewire.tenant.inventory.inventory-approvals', [
            'pending' => InventoryAdjustment::on('tenant')->with(['item', 'batch', 'location.branch:id,name', 'requester:id,name'])
                ->where('status', 'pending')->tap($scope)->oldest()->get(),
            'counts' => InventoryCount::on('tenant')->with(['location.branch:id,name', 'submitter:id,name', 'lines.item', 'lines.batch'])
                ->where('status', 'submitted')->tap($scope)->oldest()->get(),
            'recent' => InventoryAdjustment::on('tenant')->with(['item:id,name,unit', 'batch:id,lot_number', 'location:id,name', 'requester:id,name', 'decider:id,name'])
                ->whereIn('status', ['applied', 'rejected'])->tap($scope)->latest('decided_at')->limit(25)->get(),
            'me' => $this->user()->id,
        ]);
    }
}
