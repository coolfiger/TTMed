<?php

namespace App\Livewire\Tenant\Inventory;

use App\Inventory\InventoryException;
use App\Inventory\InventoryImporter;
use App\Livewire\Tenant\Inventory\Concerns\InventoryContext;
use App\Models\Tenant\Branch;
use App\Models\Tenant\InventoryCategory;
use App\Models\Tenant\InventoryItem;
use App\Models\Tenant\InventoryLocation;
use App\Models\Tenant\InventorySupplier;
use App\Services\AuditService;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Inventory masters: item catalogue (incl. spreadsheet upload), locations, suppliers, alert thresholds. */
class InventorySetup extends Component
{
    use InventoryContext, WithFileUploads;

    #[Url(as: 'section')] public string $section = 'items';
    public string $itemSearch = '';
    public bool $showInactive = false;

    public ?int $editId = null;
    public bool $editing = false;
    public array $item = [];

    public $file = null;
    public ?array $preview = null;
    public string $csv = '';

    public array $loc = ['id' => null, 'branch_id' => null, 'name' => '', 'type' => 'room'];
    public array $sup = ['id' => null, 'name' => '', 'contact_name' => '', 'phone' => '', 'email' => '', 'address' => ''];

    public function mount(?int $editId = null): void
    {
        $this->loc['branch_id'] = Branch::on('tenant')->orderByDesc('is_main')->value('id');
    }

    // ── Items ──

    private function blankItem(): array
    {
        return ['code' => '', 'name' => '', 'generic_name' => '', 'strength' => '', 'dosage_form' => '', 'item_type' => 'consumable',
            'category_id' => '', 'new_category' => '', 'unit' => 'each', 'pack_unit' => '', 'pack_size' => 1, 'reorder_level' => 0,
            'reorder_quantity' => 0, 'max_level' => '', 'unit_cost' => '0.00', 'storage' => 'room', 'is_controlled' => false,
            'track_expiry' => false, 'barcode' => '', 'supplier_id' => '', 'piece_unit' => '', 'pieces_per_pack' => '', 'expiry_warn_days' => app(\App\Inventory\InventorySettings::class)->get('inventory.default_expiry_warn_days'), 'count_group' => 'topup', 'is_active' => true];
    }

    public function create(): void
    {
        $this->reset('flash', 'flashError');
        $this->editId = null;
        $this->item = $this->blankItem();
        $this->editing = true;
    }

    public function edit(int $id): void
    {
        $this->reset('flash', 'flashError');
        $i = InventoryItem::on('tenant')->findOrFail($id);
        $this->editId = $i->id;
        $this->item = array_merge($this->blankItem(), array_intersect_key($i->toArray(), $this->blankItem()), [
            'unit_cost' => number_format($i->unit_cost / 100, 2, '.', ''), 'max_level' => $i->max_level ?? '',
            'category_id' => $i->category_id ?? '', 'supplier_id' => $i->supplier_id ?? '', 'new_category' => '',
            'generic_name' => $i->generic_name ?? '', 'strength' => $i->strength ?? '', 'dosage_form' => $i->dosage_form ?? '',
            'pack_unit' => $i->pack_unit ?? '', 'barcode' => $i->barcode ?? '',
            'piece_unit' => $i->piece_unit ?? '', 'pieces_per_pack' => $i->pieces_per_pack ?? '',
        ]);
        $this->editing = true;
    }

    public function saveItem(AuditService $audit): void
    {
        $this->reset('flash', 'flashError');
        $this->item['code'] = strtoupper(trim($this->item['code']));
        $this->validate([
            'item.code' => ['required', 'string', 'max:50', 'regex:/^[A-Z0-9._\-\/]+$/', Rule::unique('tenant.inventory_items', 'code')->ignore($this->editId)],
            'item.name' => 'required|string|max:200', 'item.generic_name' => 'nullable|string|max:150', 'item.strength' => 'nullable|string|max:60',
            'item.dosage_form' => 'nullable|string|max:40', 'item.item_type' => 'required|in:' . implode(',', array_keys(InventoryItem::TYPES)),
            'item.category_id' => 'nullable|integer', 'item.new_category' => 'nullable|string|max:100',
            'item.unit' => 'required|string|max:30', 'item.pack_unit' => 'nullable|string|max:30', 'item.pack_size' => 'required|integer|min:1|max:100000',
            'item.reorder_level' => 'required|integer|min:0', 'item.reorder_quantity' => 'required|integer|min:0', 'item.max_level' => 'nullable|integer|min:0',
            'item.unit_cost' => 'required|numeric|min:0', 'item.storage' => 'required|in:' . implode(',', array_keys(InventoryItem::STORAGE)),
            'item.barcode' => 'nullable|string|max:64', 'item.supplier_id' => 'nullable|integer', 'item.expiry_warn_days' => 'required|integer|min:7|max:730',
            'item.count_group' => 'required|in:shift,topup',
            'item.piece_unit' => 'nullable|string|max:30', 'item.pieces_per_pack' => 'nullable|integer|min:1|max:100000',
        ], ['item.code.regex' => 'Use letters, numbers and - _ . / only.'], ['item.code' => 'code', 'item.name' => 'name', 'item.unit' => 'unit']);

        $was = $this->editId ? InventoryItem::on('tenant')->find($this->editId) : null;
        $wantControlled = (bool) $this->item['is_controlled'];
        if ($was?->byBox() && (!in_array($this->item['item_type'], InventoryItem::BOXABLE_TYPES, true) || $wantControlled)) {
            $this->flashError = 'This item is tracked by the box. Switch it back to per-unit tracking before making it a medicine, vaccine or controlled drug.';
            return;
        }
        if ($was?->byBox()) {
            // The box is the counting unit; only the description of what's inside can change here.
            $this->item['unit'] = $was->unit; $this->item['pack_size'] = 1; $this->item['pack_unit'] = '';
        }
        if (($wantControlled || $was?->is_controlled) && !$this->can('inventory.controlled') && $wantControlled !== (bool) $was?->is_controlled) {
            $this->flashError = 'Only staff with controlled-drug access can mark or unmark controlled drugs.';
            return;
        }
        $catId = $this->item['category_id'] ?: null;
        if (trim($this->item['new_category']) !== '') {
            $name = trim($this->item['new_category']);
            $catId = InventoryCategory::on('tenant')->firstOrCreate(['name' => $name],
                ['code' => strtoupper(Str::limit(preg_replace('/[^A-Za-z0-9]/', '', $name), 12, '')) . '-' . strtoupper(Str::random(3)), 'is_active' => true])->id;
        }
        $data = collect($this->item)->except(['new_category'])->map(fn ($v) => $v === '' ? null : $v)->all();
        if (!$was?->byBox()) unset($data['piece_unit'], $data['pieces_per_pack']);
        $data['unit_cost'] = (int) round((float) $this->item['unit_cost'] * 100);
        $data['category_id'] = $catId;
        $data['is_controlled'] = $wantControlled;
        $data['track_expiry'] = (bool) $this->item['track_expiry'] || in_array($data['item_type'], ['medicine', 'vaccine', 'reagent'], true);
        $data['is_active'] = (bool) $this->item['is_active'];
        if ($wantControlled) $data['storage'] = 'controlled';
        if ($data['supplier_id'] && !InventorySupplier::on('tenant')->whereKey($data['supplier_id'])->exists()) $data['supplier_id'] = null;

        $item = $was ?? new InventoryItem();
        $item->setConnection('tenant');
        $item->fill($data)->save();
        $audit->logTenant($was ? 'inventory.item_updated' : 'inventory.item_created', 'inventory_item', $item->id, null,
            ['code' => $item->code, 'name' => $item->name, 'controlled' => $item->is_controlled, 'active' => $item->is_active]);
        $this->editing = false;
        $this->flash = "Saved {$item->name}.";
    }

    public function switchTracking(string $to, \App\Inventory\BoxTracking $box): void
    {
        $item = InventoryItem::on('tenant')->findOrFail($this->editId);
        $ok = $to === 'pack' ? "{$item->name} is now tracked by the " . ($item->pack_unit ?: 'box') . '.' : "{$item->name} is now tracked per {$item->piece_unit}.";
        if ($this->attempt(fn () => $to === 'pack' ? $box->convertToBoxes($this->user(), $item) : $box->convertToUnits($this->user(), $item), $ok)) {
            $this->edit($item->id);
            $this->flash = $ok;
        }
    }

    public function updatedFile(InventoryImporter $imp): void
    {
        $this->reset('flash', 'flashError', 'preview');
        $this->validate(['file' => 'required|file|max:5120|mimes:csv,txt']);
        $this->csv = file_get_contents($this->file->getRealPath());
        try { $this->preview = $imp->previewItems($this->user(), $this->csv); }
        catch (InventoryException $e) { $this->flashError = $e->getMessage(); }
    }

    public function commitItems(InventoryImporter $imp): void
    {
        $res = null;
        if ($this->attempt(function () use ($imp, &$res) { $res = $imp->commitItems($this->user(), $this->csv); }, 'Saved.')) {
            $this->flash = "Catalogue updated: {$res['creates']} added, {$res['updates']} updated.";
            $this->reset('file', 'preview', 'csv');
        }
    }

    // ── Locations ──

    public function editLocation(?int $id = null): void
    {
        $l = $id ? InventoryLocation::on('tenant')->findOrFail($id) : null;
        $this->loc = $l ? $l->only(['id', 'branch_id', 'name', 'type']) : ['id' => null, 'branch_id' => $this->loc['branch_id'], 'name' => '', 'type' => 'room'];
    }

    public function saveLocation(AuditService $audit): void
    {
        $this->reset('flash', 'flashError');
        $this->validate([
            'loc.branch_id' => 'required|integer|exists:tenant.branches,id',
            'loc.name' => ['required', 'string', 'max:100', Rule::unique('tenant.inventory_locations', 'name')->where('branch_id', $this->loc['branch_id'])->ignore($this->loc['id'])],
            'loc.type' => 'required|in:' . implode(',', array_keys(InventoryLocation::TYPES)),
        ], [], ['loc.name' => 'name', 'loc.branch_id' => 'branch']);
        $l = InventoryLocation::on('tenant')->updateOrCreate(['id' => $this->loc['id']], ['branch_id' => $this->loc['branch_id'], 'name' => trim($this->loc['name']), 'type' => $this->loc['type']]);
        $audit->logTenant('inventory.location_saved', 'inventory_location', $l->id, null, ['name' => $l->name]);
        $this->flash = "Saved {$l->name}.";
        $this->editLocation();
    }

    public function toggleLocation(int $id): void
    {
        $l = InventoryLocation::on('tenant')->findOrFail($id);
        if ($l->is_active && $l->stock()->where('quantity', '>', 0)->exists()) {
            $this->flashError = "{$l->name} still holds stock. Move it out first.";
            return;
        }
        $l->update(['is_active' => !$l->is_active]);
    }

    // ── Suppliers ──

    public function editSupplier(?int $id = null): void
    {
        $s = $id ? InventorySupplier::on('tenant')->findOrFail($id) : null;
        $this->sup = $s ? array_map(fn ($v) => $v ?? '', $s->only(['id', 'name', 'contact_name', 'phone', 'email', 'address'])) : ['id' => null, 'name' => '', 'contact_name' => '', 'phone' => '', 'email' => '', 'address' => ''];
    }

    public function saveSupplier(): void
    {
        $this->reset('flash', 'flashError');
        $this->validate(['sup.name' => 'required|string|max:150', 'sup.contact_name' => 'nullable|string|max:120', 'sup.phone' => 'nullable|string|max:40',
            'sup.email' => 'nullable|email|max:150', 'sup.address' => 'nullable|string|max:255'], [], ['sup.name' => 'name']);
        $data = collect($this->sup)->except('id')->map(fn ($v) => trim((string) $v) ?: null)->all();
        $s = InventorySupplier::on('tenant')->updateOrCreate(['id' => $this->sup['id'] ?: null], $data);
        $this->flash = "Saved {$s->name}.";
        $this->editSupplier();
    }

    public function toggleSupplier(int $id): void
    {
        $s = InventorySupplier::on('tenant')->findOrFail($id);
        $s->update(['is_active' => !$s->is_active]);
    }

    public function render()
    {
        return view('livewire.tenant.inventory.inventory-setup', [
            'items' => $this->section === 'items' ? InventoryItem::on('tenant')->with('category:id,name')
                ->when(!$this->showInactive, fn ($q) => $q->where('is_active', true))
                ->when(trim($this->itemSearch) !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%' . trim($this->itemSearch) . '%')->orWhere('code', 'like', '%' . trim($this->itemSearch) . '%')))
                ->orderBy('name')->limit(300)->get() : collect(),
            'categories' => InventoryCategory::on('tenant')->orderBy('name')->get(['id', 'name']),
            'suppliers' => InventorySupplier::on('tenant')->orderBy('name')->get(),
            'locations' => InventoryLocation::on('tenant')->with('branch:id,name')->withSum('stock as on_hand', 'quantity')->orderBy('branch_id')->orderBy('sort_order')->orderBy('name')->get(),
            'branches' => Branch::on('tenant')->orderByDesc('is_main')->orderBy('name')->get(['id', 'name']),
            'canControlled' => $this->can('inventory.controlled'),
            'editItem' => $this->editing && $this->editId ? InventoryItem::on('tenant')->find($this->editId) : null,
            'boxBlockers' => $this->editing && $this->editId && ($ei = InventoryItem::on('tenant')->find($this->editId))
                ? app(\App\Inventory\BoxTracking::class)->blockers($ei, $ei->byBox() ? 'unit' : 'pack') : [],
        ]);
    }
}
