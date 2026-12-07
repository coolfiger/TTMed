<?php

namespace App\Livewire\Tenant\Purchasing;

use App\Models\Tenant\InventorySupplier;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app-workspace')]
class SupplierList extends Component
{
    use WithPagination;

    #[Url(as: 'q')] public string $search = '';
    #[Url] public bool $inactive = false;

    public function mount(): void
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('purchasing.view'), 403);
    }

    public function updating(): void { $this->resetPage(); }

    public function render()
    {
        $t = '%' . trim($this->search) . '%';
        $suppliers = InventorySupplier::on('tenant')
            ->when(!$this->inactive, fn ($q) => $q->where('is_active', true))
            ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', $t)->orWhere('supplier_number', 'like', $t)->orWhere('code', 'like', $t)->orWhere('contact_name', 'like', $t)->orWhere('phone', 'like', $t)))
            ->withCount(['orders as open_orders' => fn ($q) => $q->whereIn('status', ['pending_approval', 'approved', 'ordered', 'partially_received'])])
            ->withMax('orders as last_order', 'order_date')
            ->orderBy('name')->paginate(30);
        return view('livewire.tenant.purchasing.supplier-list', [
            'suppliers' => $suppliers,
            'canCreate' => Auth::guard('tenant')->user()->hasPermission('purchasing.create'),
        ]);
    }
}
