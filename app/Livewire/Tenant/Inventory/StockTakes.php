<?php

namespace App\Livewire\Tenant\Inventory;

use App\Inventory\StockService;
use App\Livewire\Tenant\Inventory\Concerns\InventoryContext;
use App\Models\Tenant\InventoryCount;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Count a location's stock. The expected figures are hidden while counting (a blind count). */
class StockTakes extends Component
{
    use InventoryContext;

    public int $branchId = 0;
    public ?int $newLocation = null;
    #[Url(as: 'count')] public ?int $countId = null;
    public array $counted = [];
    public array $lineNotes = [];

    public function mount(int $branchId = 0): void
    {
        abort_unless($this->user()->hasPermission('inventory.count'), 403);
        $this->branchId = $branchId;
        $this->newLocation = $this->locations($branchId)->first()?->id;
    }

    private function current(): InventoryCount
    {
        return InventoryCount::on('tenant')->with('location')->findOrFail($this->countId);
    }

    public function start(StockService $svc): void
    {
        $count = null;
        if ($this->attempt(function () use ($svc, &$count) {
            $count = $svc->startCount($this->user(), $this->location((int) $this->newLocation));
        }, 'Stock take started. Count what is physically there.')) {
            $this->countId = $count->id;
            $this->counted = $this->lineNotes = [];
        }
    }

    public function open(int $id): void
    {
        $this->countId = $id;
        $this->counted = $this->lineNotes = [];
        $this->reset('flash', 'flashError');
    }

    public function submit(StockService $svc): void
    {
        $count = $this->current();
        foreach ($this->lineNotes as $lineId => $note) {
            $count->lines()->whereKey($lineId)->update(['note' => mb_substr((string) $note, 0, 255) ?: null]);
        }
        $res = null;
        if ($this->attempt(function () use ($svc, $count, &$res) { $res = $svc->submitCount($this->user(), $count, $this->counted); }, 'Submitted.')) {
            $this->flash = $res->status === 'approved' ? 'Stock take complete: stock updated.' : 'Submitted. An inventory master will review the differences.';
        }
    }

    public function cancel(StockService $svc): void
    {
        if ($this->attempt(fn () => $svc->cancelCount($this->user(), $this->current()), 'Stock take cancelled.')) $this->countId = null;
    }

    public function render()
    {
        $count = $this->countId ? InventoryCount::on('tenant')->with(['location.branch:id,name', 'lines.item', 'lines.batch', 'starter:id,name'])->find($this->countId) : null;
        if ($count && !$this->can('inventory.manage') && $this->user()->branch_id && (int) $count->branch_id !== (int) $this->user()->branch_id) $count = null;
        return view('livewire.tenant.inventory.stock-takes', [
            'count' => $count,
            'locs' => $this->locations($this->branchId),
            'history' => InventoryCount::on('tenant')->with(['location:id,name', 'starter:id,name', 'submitter:id,name'])
                ->when($this->branchId, fn ($q) => $q->where('branch_id', $this->branchId))->latest('id')->limit(20)->get(),
        ]);
    }
}
