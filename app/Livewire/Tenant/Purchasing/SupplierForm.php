<?php

namespace App\Livewire\Tenant\Purchasing;

use App\Models\Tenant\InventorySupplier;
use App\Services\AuditService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app-workspace')]
class SupplierForm extends Component
{
    public ?int $supplierId = null;
    public ?string $supplierNumber = null;
    public array $f = [];

    private const FIELDS = ['name', 'code', 'contact_name', 'phone', 'email', 'order_email', 'address', 'city', 'website',
        'vat_number', 'bir_number', 'account_number', 'payment_terms_days', 'lead_time_days', 'notes', 'is_active'];

    public function mount(?int $id = null): void
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('purchasing.create'), 403);
        $this->f = array_fill_keys(self::FIELDS, '') + [];
        $this->f['payment_terms_days'] = 30;
        $this->f['is_active'] = true;
        if ($id) {
            $s = InventorySupplier::on('tenant')->findOrFail($id);
            $this->supplierId = $s->id;
            $this->supplierNumber = $s->supplier_number;
            foreach (self::FIELDS as $k) $this->f[$k] = $s->{$k} ?? '';
            $this->f['is_active'] = (bool) $s->is_active;
        }
    }

    public function save(AuditService $audit)
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('purchasing.create'), 403);
        $this->f['code'] = strtoupper(trim((string) $this->f['code']));
        $this->validate([
            'f.name' => 'required|string|max:150',
            'f.code' => ['nullable', 'string', 'max:30', 'regex:/^[A-Z0-9_\-]+$/', Rule::unique('tenant.inventory_suppliers', 'code')->ignore($this->supplierId)],
            'f.contact_name' => 'nullable|string|max:120', 'f.phone' => 'nullable|string|max:40',
            'f.email' => 'nullable|email|max:150', 'f.order_email' => 'nullable|email|max:150',
            'f.address' => 'nullable|string|max:255', 'f.city' => 'nullable|string|max:80', 'f.website' => 'nullable|url|max:150',
            'f.vat_number' => 'nullable|string|max:40', 'f.bir_number' => 'nullable|string|max:40', 'f.account_number' => 'nullable|string|max:60',
            'f.payment_terms_days' => 'required|integer|min:0|max:365', 'f.lead_time_days' => 'nullable|integer|min:0|max:365',
            'f.notes' => 'nullable|string|max:500',
        ], ['f.code.regex' => 'Use letters, numbers, - and _ only.'], [
            'f.name' => 'name', 'f.code' => 'code', 'f.email' => 'email', 'f.order_email' => 'order email', 'f.website' => 'website',
            'f.payment_terms_days' => 'payment terms', 'f.lead_time_days' => 'lead time',
        ]);
        $data = [];
        foreach (self::FIELDS as $k) {
            $v = is_string($this->f[$k]) ? trim($this->f[$k]) : $this->f[$k];
            $data[$k] = $v === '' ? null : $v;
        }
        $data['is_active'] = (bool) $this->f['is_active'];
        $data['payment_terms_days'] = (int) $this->f['payment_terms_days'];

        $old = $this->supplierId ? InventorySupplier::on('tenant')->find($this->supplierId) : null;
        $s = $old ?? new InventorySupplier();
        $s->setConnection('tenant');
        $before = $old?->only(self::FIELDS);
        $s->fill($data)->save();
        $audit->logTenant($old ? 'purchasing.supplier_updated' : 'purchasing.supplier_created', 'inventory_supplier', $s->id,
            $before ? array_diff_assoc(array_map('strval', $before), array_map('strval', $s->only(self::FIELDS))) : null,
            $old ? array_diff_assoc(array_map('strval', $s->only(self::FIELDS)), array_map('strval', $before)) : ['name' => $s->name, 'supplier_number' => $s->supplier_number]);
        session()->flash('message', $old ? "Saved {$s->name}." : "Added {$s->name} as supplier {$s->supplier_number}.");
        return $this->redirectRoute('tenant.purchasing.suppliers.show', $s->id, navigate: false);
    }

    public function render()
    {
        return view('livewire.tenant.purchasing.supplier-form');
    }
}
