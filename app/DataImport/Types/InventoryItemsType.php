<?php

namespace App\DataImport\Types;

use App\DataImport\ImportContext;
use App\DataImport\ImportType;
use App\DataImport\RowError;
use App\DataImport\Values;
use App\Models\Tenant\DataImportRow;
use App\Models\Tenant\InventoryCategory;
use App\Models\Tenant\InventoryItem;
use App\Models\Tenant\InventorySupplier;
use Illuminate\Support\Str;

/** The inventory catalogue. An item whose code or barcode is already in TTMed is skipped, never updated. */
class InventoryItemsType extends ImportType
{
    public function key(): string { return 'inventory_items'; }
    public function label(): string { return 'Inventory items'; }
    public function group(): string { return 'Inventory and purchasing'; }
    public function description(): string { return 'The catalogue of medicines, vaccines and supplies (no quantities: use Opening stock for that).'; }
    public function permissions(): array { return ['inventory.manage']; }

    public function columns(): array
    {
        return [
            'code' => ['Item code', false, 'Your code for the item. Blank: TTMed makes one.', 'AMOX-500', ['item_code', 'sku', 'product_code', 'stock_code']],
            'name' => ['Name', true, '', 'Amoxicillin 500mg capsules', ['item_name', 'description', 'product', 'item']],
            'type' => ['Type', false, implode(', ', array_keys(InventoryItem::TYPES)) . ' (blank = consumable)', 'medicine', ['item_type', 'category_type']],
            'generic_name' => ['Generic name', false, '', 'Amoxicillin', ['generic']],
            'strength' => ['Strength', false, '', '500mg', []],
            'dosage_form' => ['Form', false, 'tablet, capsule, syrup, injection…', 'capsule', ['form']],
            'unit' => ['Unit', false, 'What you count in (blank = each)', 'capsule', ['uom', 'unit_of_measure']],
            'pack_unit' => ['Pack', false, '', 'box', []],
            'pack_size' => ['Pack size', false, 'Units per pack', '100', ['units_per_pack']],
            'category' => ['Category', false, 'Created if it does not exist', 'Antibiotics', ['group']],
            'supplier' => ['Supplier', false, 'Name of a supplier already in TTMed', '', ['vendor', 'preferred_supplier']],
            'reorder_level' => ['Reorder level', false, '', '200', ['min', 'minimum', 'reorder_point']],
            'reorder_quantity' => ['Reorder quantity', false, '', '500', ['reorder_qty']],
            'max_level' => ['Maximum level', false, '', '2000', ['max', 'maximum']],
            'unit_cost' => ['Unit cost', false, 'TT$ per unit', '0.45', ['cost', 'price', 'cost_price']],
            'storage' => ['Storage', false, 'room, fridge, freezer or controlled', 'room', []],
            'controlled' => ['Controlled drug', false, 'yes or no', 'no', ['is_controlled', 'dangerous_drug']],
            'track_expiry' => ['Track expiry', false, 'yes or no (always yes for medicines, vaccines and reagents)', 'yes', ['expiry']],
            'barcode' => ['Barcode', false, '', '', ['upc', 'ean']],
        ];
    }

    public function check(array $in, DataImportRow $row, ImportContext $ctx): void
    {
        $name = Values::text($in['name'] ?? '', 200) ?? throw new RowError('Name is required.');
        $code = Values::text(strtoupper($in['code'] ?? ''), 50);
        $type = Values::choice($in['type'] ?? '', 'Type', InventoryItem::TYPES, ['drug' => 'medicine', 'medication' => 'medicine', 'supply' => 'consumable', 'supplies' => 'consumable', 'reagent_kit' => 'reagent', 'test_kit' => 'reagent']) ?? 'consumable';
        $storage = Values::choice($in['storage'] ?? '', 'Storage', InventoryItem::STORAGE, ['refrigerated' => 'fridge', 'refrigerator' => 'fridge', 'cold' => 'fridge', 'ambient' => 'room', 'room_temp' => 'room', 'locked' => 'controlled']) ?? 'room';
        $controlled = (bool) Values::bool($in['controlled'] ?? '', 'Controlled drug');
        if ($controlled && !$ctx->user->hasPermission('inventory.controlled')) throw new RowError('Only staff with controlled-drug access can import controlled drugs.');
        $d = array_filter([
            'code' => $code, 'name' => $name, 'item_type' => $type,
            'generic_name' => Values::text($in['generic_name'] ?? '', 150), 'strength' => Values::text($in['strength'] ?? '', 50),
            'dosage_form' => Values::text($in['dosage_form'] ?? '', 50), 'unit' => Values::text($in['unit'] ?? '', 30) ?? 'each',
            'pack_unit' => Values::text($in['pack_unit'] ?? '', 30), 'pack_size' => Values::int($in['pack_size'] ?? '', 'Pack size', 1, 100000),
            'reorder_level' => Values::int($in['reorder_level'] ?? '', 'Reorder level'), 'reorder_quantity' => Values::int($in['reorder_quantity'] ?? '', 'Reorder quantity'),
            'max_level' => Values::int($in['max_level'] ?? '', 'Maximum level'), 'unit_cost' => Values::money($in['unit_cost'] ?? '', 'Unit cost'),
            'storage' => $controlled ? 'controlled' : $storage, 'barcode' => Values::text($in['barcode'] ?? '', 100),
            'category' => Values::text($in['category'] ?? '', 100),
        ], fn ($v) => $v !== null);
        $d['is_controlled'] = $controlled;
        $d['track_expiry'] = (bool) Values::bool($in['track_expiry'] ?? '', 'Track expiry') || in_array($type, ['medicine', 'vaccine', 'reagent'], true);
        if ($s = Values::text($in['supplier'] ?? '')) {
            $d['supplier_id'] = InventorySupplier::on('tenant')->whereRaw('LOWER(name) = ?', [mb_strtolower($s)])->value('id')
                ?? throw new RowError("Supplier '{$s}' is not in TTMed. Import suppliers first, or leave it blank.");
        }

        $row->dedupe_key = $code ? 'C:' . $code : 'N:' . Values::norm($name);
        if ($line = $ctx->seenEarlier($row, $row->dedupe_key)) {
            $this->duplicate($row, $d, "Same item as row {$line} of this file.");
            return;
        }
        if ($code && ($it = InventoryItem::on('tenant')->where('code', $code)->first())) {
            $this->duplicate($row, $d, "Item code {$code} is already in TTMed ({$it->name}). It was not changed.", $it->id);
            return;
        }
        if (!empty($d['barcode']) && ($it = InventoryItem::on('tenant')->where('barcode', $d['barcode'])->first())) {
            $this->duplicate($row, $d, "Barcode {$d['barcode']} is already on {$it->name} ({$it->code}).", $it->id);
            return;
        }
        $norm = Values::norm($name);
        $similar = InventoryItem::on('tenant')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first()
            ?? InventoryItem::on('tenant')->where('name', 'like', mb_substr($name, 0, 6) . '%')->limit(200)->get()->first(fn ($i) => Values::norm($i->name) === $norm);
        if ($similar) {
            $this->decide($row, $d, 'similar_item', "TTMed already has an item with this name: {$similar->name} ({$similar->code}).",
                [['id' => $similar->id, 'number' => $similar->code, 'name' => $similar->name, 'reasons' => ['Same name']]]);
            return;
        }
        $this->ready($row, $d);
    }

    public function decisions(DataImportRow $row): array
    {
        return ['create' => 'Different item: import', 'skip' => 'Same item: skip'];
    }

    public function commit(DataImportRow $row, ImportContext $ctx): void
    {
        if ($row->status === 'duplicate') return;
        $d = $row->data;
        if (!empty($d['code']) && ($it = InventoryItem::on('tenant')->where('code', $d['code'])->first())) {
            $this->done($row, 'duplicate', "Item code {$d['code']} is already in TTMed.", $it->id);
            return;
        }
        if ($d['is_controlled'] && !$ctx->user->hasPermission('inventory.controlled')) throw new RowError('Controlled drugs need controlled-drug access.');
        $cat = null;
        if (!empty($d['category'])) {
            $cat = InventoryCategory::on('tenant')->whereRaw('LOWER(name) = ?', [mb_strtolower($d['category'])])->first()
                ?? InventoryCategory::on('tenant')->create(['name' => $d['category'], 'is_active' => true,
                    'code' => strtoupper(Str::limit(Str::slug($d['category'], ''), 16, '')) . random_int(10, 99)]);
        }
        $code = $d['code'] ?? $this->makeCode($d['name']);
        $item = InventoryItem::on('tenant')->create(collect($d)->except(['category', 'code'])->all()
            + ['code' => $code, 'category_id' => $cat?->id, 'is_active' => true]);
        $this->done($row, 'imported', "Added {$item->name} ({$item->code}).", $item->id);
    }

    private function makeCode(string $name): string
    {
        $base = strtoupper(Str::limit(preg_replace('/[^A-Za-z0-9]/', '', $name), 8, '')) ?: 'ITEM';
        $code = $base;
        $n = 1;
        while (InventoryItem::on('tenant')->where('code', $code)->exists()) $code = $base . '-' . (++$n);
        return $code;
    }

    public function summary(DataImportRow $row): string
    {
        $d = $row->data ?: [];
        return ($d['name'] ?? ($row->raw['name'] ?? reset($row->raw))) . (isset($d['code']) ? " ({$d['code']})" : '') . (isset($d['item_type']) ? " · {$d['item_type']}" : '');
    }
}
