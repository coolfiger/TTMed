<?php

namespace App\Livewire\Tenant\Services;

use App\Models\Tenant\Service;
use App\Models\Tenant\ServiceAddon;
use App\Models\Tenant\ServiceCategory;
use App\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app-workspace')]
class ServiceForm extends Component
{
    #[Locked] public ?int $serviceId = null;

    public string $code = '';
    public string $name = '';
    public string $description = '';
    public ?int $categoryId = null;
    public string $kind = 'other';
    public string $unitLabel = '';
    public string $priceInput = '0.00';    // display: dollars
    public string $costInput = '0.00';
    public string $taxRate = '0';
    public bool $taxable = false;
    public bool $isActive = true;
    public bool $isDefault = false;
    public int $sortOrder = 0;

    /** Add-ons offered with this item: [['service_id'=>, 'qty'=>, 'auto'=>bool], ...] */
    public array $addons = [];
    public string $addonPick = '';

    // The route parameter is {service}.
    public function mount($service = null): void
    {
        if ($service) {
            $s = Service::findOrFail((int) (is_object($service) ? $service->id : $service));
            $this->serviceId = $s->id;
            $this->fill([
                'code'        => $s->code,
                'name'        => $s->name,
                'description' => $s->description ?? '',
                'categoryId'  => $s->category_id,
                'kind'        => $s->kind ?: 'other',
                'unitLabel'   => $s->unit_label ?? '',
                'priceInput'  => number_format($s->price / 100, 2, '.', ''),
                'costInput'   => number_format(($s->cost ?? 0) / 100, 2, '.', ''),
                'taxRate'     => (string) $s->tax_rate,
                'taxable'     => (bool) $s->taxable,
                'isActive'    => (bool) $s->is_active,
                'isDefault'   => (bool) $s->is_default,
                'sortOrder'   => (int) $s->sort_order,
            ]);
            $this->addons = $s->addons->map(fn ($a) => ['service_id' => $a->addon_service_id, 'qty' => $a->default_quantity, 'auto' => $a->auto_add])->all();
        }
    }

    public function addAddon(): void
    {
        $id = (int) $this->addonPick;
        $this->addonPick = '';
        if (!$id || $id === $this->serviceId || collect($this->addons)->contains('service_id', $id)) return;
        if (!Service::whereKey($id)->exists()) return;
        $this->addons[] = ['service_id' => $id, 'qty' => 1, 'auto' => false];
    }

    public function removeAddon(int $i): void
    {
        unset($this->addons[$i]);
        $this->addons = array_values($this->addons);
    }

    public function save(): void
    {
        $this->validate([
            'code'        => ['required', 'string', 'max:50', 'alpha_dash',
                Rule::unique('tenant.services', 'code')->ignore($this->serviceId)],
            'name'        => 'required|string|max:200',
            'kind'        => ['required', Rule::in(array_keys(Service::KINDS))],
            'unitLabel'   => 'nullable|string|max:30',
            'priceInput'  => 'required|numeric|min:0',
            'costInput'   => 'required|numeric|min:0',
            'taxRate'     => 'required|numeric|min:0|max:100',
            'addons.*.qty' => 'required|integer|min:1|max:99',
        ], ['code.unique' => 'Another item already uses this code.']);

        $data = [
            'code'        => strtoupper($this->code),
            'name'        => $this->name,
            'description' => $this->description ?: null,
            'category_id' => $this->categoryId ?: null,
            'kind'        => $this->kind,
            'unit_label'  => trim($this->unitLabel) ?: null,
            'price'       => (int) round((float) $this->priceInput * 100),
            'cost'        => (int) round((float) $this->costInput * 100),
            'tax_rate'    => $this->taxRate,
            'taxable'     => $this->taxable,
            'is_active'   => $this->isActive,
            'is_default'  => $this->isDefault,
            'sort_order'  => $this->sortOrder,
        ];

        $old = $this->serviceId ? Service::with('addons')->find($this->serviceId) : null;
        $oldValues = $old ? $old->only(array_keys($data)) + ['add_ons' => $old->addons->pluck('addon_service_id')->all()] : null;

        $id = DB::connection('tenant')->transaction(function () use ($data, $old) {
            $s = $old ? tap($old)->update($data) : Service::create($data);
            ServiceAddon::where('service_id', $s->id)->delete();
            foreach (array_values($this->addons) as $i => $a) {
                if ((int) $a['service_id'] === $s->id) continue;
                ServiceAddon::create(['service_id' => $s->id, 'addon_service_id' => (int) $a['service_id'],
                    'default_quantity' => max(1, (int) $a['qty']), 'auto_add' => (bool) ($a['auto'] ?? false), 'sort_order' => $i]);
            }
            return $s->id;
        });

        app(AuditService::class)->logTenant(
            $old ? 'service.updated' : 'service.created', 'Service', $id, $oldValues,
            $data + ['add_ons' => collect($this->addons)->pluck('service_id')->all()],
            ($old ? 'Price list item updated: ' : 'Price list item created: ') . $data['name'],
        );

        session()->flash('message', 'Service saved.');
        $this->redirect(route('tenant.services.index'));
    }

    public function render(): \Illuminate\View\View
    {
        $all = Service::orderBy('name')->get(['id', 'code', 'name', 'price', 'is_active', 'kind']);
        return view('livewire.tenant.services.service-form', [
            'categories' => ServiceCategory::where('is_active', true)->orderBy('name')->get(),
            'catalog'    => $all->keyBy('id'),
            'editing'    => (bool) $this->serviceId,
        ]);
    }
}
