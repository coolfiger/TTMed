<?php

namespace App\Livewire\Tenant\Purchasing;

use App\Models\Tenant\InventorySupplier;
use App\Models\Tenant\PurchaseOrder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app-workspace')]
class PurchaseOrderList extends Component
{
    use WithPagination;

    public const VIEWS = [
        'open'      => ['Open', ['draft', 'pending_approval', 'approved', 'ordered', 'partially_received']],
        'approval'  => ['Awaiting approval', ['pending_approval']],
        'receive'   => ['To receive', ['approved', 'ordered', 'partially_received']],
        'drafts'    => ['Drafts', ['draft']],
        'done'      => ['Completed', ['received', 'closed']],
        'cancelled' => ['Cancelled', ['cancelled']],
        'all'       => ['All', null],
    ];

    #[Url] public string $view = 'open';
    #[Url(as: 'q')] public string $search = '';
    #[Url] public int $supplier = 0;

    public function mount(): void
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('purchasing.view'), 403);
        if (!isset(self::VIEWS[$this->view])) $this->view = 'open';
    }

    public function updating(): void { $this->resetPage(); }

    public function render()
    {
        $statuses = self::VIEWS[$this->view][1] ?? null;
        $orders = PurchaseOrder::on('tenant')->with(['supplier:id,name,supplier_number', 'location:id,name', 'creator:id,name'])
            ->withCount(['lines as lines_total', 'lines as lines_done' => fn ($q) => $q->whereRaw('quantity_received + quantity_cancelled >= quantity')])
            ->when($statuses, fn ($q) => $q->whereIn('status', $statuses))
            ->when($this->supplier, fn ($q) => $q->where('supplier_id', $this->supplier))
            ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($q) => $q->where('po_number', 'like', '%' . trim($this->search) . '%')
                ->orWhere('supplier_reference', 'like', '%' . trim($this->search) . '%')
                ->orWhereHas('supplier', fn ($s) => $s->where('supplier_number', 'like', '%' . trim($this->search) . '%')->orWhere('name', 'like', '%' . trim($this->search) . '%'))))
            ->latest('order_date')->latest('id')->paginate(30);
        $counts = PurchaseOrder::on('tenant')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        return view('livewire.tenant.purchasing.purchase-order-list', [
            'orders' => $orders,
            'counts' => $counts,
            'suppliers' => InventorySupplier::on('tenant')->orderBy('name')->get(['id', 'name']),
            'canCreate' => Auth::guard('tenant')->user()->hasPermission('purchasing.create'),
        ]);
    }
}
