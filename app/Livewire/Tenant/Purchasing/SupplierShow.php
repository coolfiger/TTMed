<?php

namespace App\Livewire\Tenant\Purchasing;

use App\Models\Tenant\InventoryItem;
use App\Models\Tenant\InventoryReceipt;
use App\Models\Tenant\InventorySupplier;
use App\Models\Tenant\PurchaseOrder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app-workspace')]
class SupplierShow extends Component
{
    public int $supplierId;

    public function mount(int $id): void
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('purchasing.view'), 403);
        $this->supplierId = InventorySupplier::on('tenant')->findOrFail($id)->id;
    }

    public function render()
    {
        $s = InventorySupplier::on('tenant')->findOrFail($this->supplierId);
        $orders = PurchaseOrder::on('tenant')->where('supplier_id', $s->id)->latest('order_date')->latest('id')->limit(50)->get();
        $year = now()->startOfYear();
        return view('livewire.tenant.purchasing.supplier-show', [
            's' => $s,
            'orders' => $orders,
            'items' => InventoryItem::on('tenant')->where('supplier_id', $s->id)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'unit', 'unit_cost']),
            'spendYear' => (int) InventoryReceipt::on('tenant')->where('supplier_id', $s->id)->where('received_on', '>=', $year)->sum('total_cost'),
            'openValue' => (int) $orders->whereIn('status', ['pending_approval', 'approved', 'ordered', 'partially_received'])->sum('total'),
            'canCreate' => Auth::guard('tenant')->user()->hasPermission('purchasing.create'),
        ]);
    }
}
