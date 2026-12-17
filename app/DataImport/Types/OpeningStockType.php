<?php

namespace App\DataImport\Types;

use App\DataImport\ImportContext;
use App\DataImport\ImportType;
use App\DataImport\RowError;
use App\DataImport\Values;
use App\Inventory\InventoryException;
use App\Inventory\StockService;
use App\Models\Tenant\DataImportRow;
use App\Models\Tenant\InventoryBatch;
use App\Models\Tenant\InventoryItem;
use App\Models\Tenant\InventoryLocation;
use App\Models\Tenant\InventoryStock;

/**
 * Stock on hand when the centre moves to TTMed, received lot by lot. A lot that already has stock
 * at that location is skipped, so loading the same file twice never doubles the count.
 */
class OpeningStockType extends ImportType
{
    public function key(): string { return 'opening_stock'; }
    public function label(): string { return 'Opening stock'; }
    public function group(): string { return 'Inventory and purchasing'; }
    public function description(): string { return 'Quantities on hand, by lot and expiry, for items already in the catalogue.'; }
    public function permissions(): array { return ['inventory.manage']; }

    public function columns(): array
    {
        return [
            'code' => ['Item code or barcode', false, 'Code of an item already in TTMed', 'AMOX-500', ['item_code', 'sku', 'barcode', 'product_code']],
            'name' => ['Item name', false, 'Used when there is no code. Must match exactly one item.', '', ['item_name', 'item', 'product', 'description']],
            'quantity' => ['Quantity', true, 'Whole number, in the item\'s unit', '500', ['qty', 'on_hand', 'stock', 'balance', 'quantity_on_hand']],
            'lot_number' => ['Lot number', false, 'Required for medicines, vaccines and reagents', 'AB1234', ['lot', 'batch', 'batch_number']],
            'expiry_date' => ['Expiry', false, 'YYYY-MM-DD, DD/MM/YYYY or MM/YYYY', '06/2027', ['expiry', 'exp', 'expires', 'expiration_date']],
            'unit_cost' => ['Unit cost', false, 'TT$. Blank: the item\'s cost.', '0.45', ['cost', 'cost_price']],
            'location' => ['Location', false, 'Store room or shelf name. Blank: the location chosen for this import.', '', ['store', 'store_room', 'warehouse']],
        ];
    }

    public function requiredAny(): array
    {
        return [['fields' => ['code', 'name'], 'message' => 'Match the item code or the item name column.']];
    }

    public function settings(): array
    {
        $locs = InventoryLocation::on('tenant')->where('is_active', true)->with('branch:id,name')->orderBy('name')->get()
            ->mapWithKeys(fn ($l) => [$l->id => $l->name . ($l->branch ? ' · ' . $l->branch->name : '')])->all();
        return ['location_id' => ['Location for rows without one', $locs, array_key_first($locs)]];
    }

    public function check(array $in, DataImportRow $row, ImportContext $ctx): void
    {
        $code = Values::text($in['code'] ?? '', 100);
        $name = Values::text($in['name'] ?? '', 200);
        if ($code) {
            $item = InventoryItem::on('tenant')->where('code', strtoupper($code))->orWhere('barcode', $code)->first()
                ?? throw new RowError("No item with code or barcode {$code}. Import the item first.");
        } elseif ($name) {
            $hits = InventoryItem::on('tenant')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->limit(2)->get();
            if ($hits->count() > 1) throw new RowError("More than one item is called {$name}. Use the item code.");
            $item = $hits->first() ?? throw new RowError("No item called {$name}. Import the item first.");
        } else {
            throw new RowError('Item code or name is required.');
        }
        if ($item->is_controlled && !$ctx->user->hasPermission('inventory.controlled')) throw new RowError("{$item->name} is a controlled drug.");
        $qty = Values::int($in['quantity'] ?? '', 'Quantity', 0, 10000000) ?? throw new RowError('Quantity is required.');
        if ($qty === 0) {
            $this->duplicate($row, ['item_id' => $item->id, 'item' => $item->name, 'quantity' => 0], 'Quantity is zero: nothing to load.');
            return;
        }
        $expiry = $this->expiry($in['expiry_date'] ?? '', $ctx);
        $lot = Values::text($in['lot_number'] ?? '', 60);
        if ($item->needsBatchDetails() && (!$lot || !$expiry)) throw new RowError("{$item->name} needs a lot number and expiry date.");
        if ($expiry && $expiry < today()->toDateString()) throw new RowError('Lot ' . ($lot ?? '') . " expired on {$expiry}. Leave expired stock out.");

        if ($l = Values::text($in['location'] ?? '')) {
            $loc = InventoryLocation::on('tenant')->where('is_active', true)->whereRaw('LOWER(name) = ?', [mb_strtolower($l)])->first()
                ?? throw new RowError("Location '{$l}' does not exist.");
        } else {
            $loc = InventoryLocation::on('tenant')->where('is_active', true)->find($ctx->option('location_id'))
                ?? throw new RowError('Choose a location for this import, or add a location column.');
        }
        $d = ['item_id' => $item->id, 'item' => $item->name, 'code' => $item->code, 'quantity' => $qty, 'lot_number' => $lot, 'expiry_date' => $expiry,
            'unit_cost' => Values::money($in['unit_cost'] ?? '', 'Unit cost') ?? (int) $item->unit_cost, 'location_id' => $loc->id, 'location' => $loc->name];

        $row->dedupe_key = $item->id . '|' . mb_strtolower($lot ?? '') . '|' . $loc->id;
        if ($line = $ctx->seenEarlier($row, $row->dedupe_key)) throw new RowError("Same item, lot and location as row {$line}. Add the quantities together in one row.");
        if ($batch = InventoryBatch::on('tenant')->where('item_id', $item->id)->where('lot_number', $lot ?: '__none__')->first()) {
            if ($expiry && $batch->expiry_date && $batch->expiry_date->toDateString() !== $expiry) {
                throw new RowError("Lot {$lot} is already on file with expiry {$batch->expiry_date->toDateString()}. Check the expiry date.");
            }
            $have = (int) InventoryStock::on('tenant')->where('batch_id', $batch->id)->where('location_id', $loc->id)->sum('quantity');
            if ($have > 0) {
                $this->duplicate($row, $d, "Lot {$lot} already has {$have} in stock at {$loc->name}. Not loaded again.", $batch->id);
                return;
            }
        }
        if (!$lot && InventoryStock::on('tenant')->where('item_id', $item->id)->where('location_id', $loc->id)->where('quantity', '>', 0)->exists()) {
            $this->decide($row, $d, 'similar_item', "{$item->name} already has stock at {$loc->name}. Add this quantity as well, or skip?");
            return;
        }
        $this->ready($row, $d);
    }

    private function expiry(string $v, ImportContext $ctx): ?string
    {
        $v = trim($v);
        if ($v === '') return null;
        if (preg_match('#^(\d{1,2})[/\-.](\d{4})$#', $v) || preg_match('#^(\d{4})[/\-.](\d{1,2})$#', $v)) {
            try {
                return \App\Inventory\InventoryImporter::expiry($v);
            } catch (InventoryException $e) {
                throw new RowError($e->getMessage());
            }
        }
        return $ctx->values->date($v, 'Expiry', true);
    }

    public function decisions(DataImportRow $row): array
    {
        return ['create' => 'Add this stock', 'skip' => 'Skip'];
    }

    public function commit(DataImportRow $row, ImportContext $ctx): void
    {
        if ($row->status === 'duplicate') return;
        $d = $row->data;
        $loc = InventoryLocation::on('tenant')->find($d['location_id']) ?? throw new RowError('The location no longer exists.');
        if ($d['lot_number'] && ($batch = InventoryBatch::on('tenant')->where('item_id', $d['item_id'])->where('lot_number', $d['lot_number'])->first())
            && InventoryStock::on('tenant')->where('batch_id', $batch->id)->where('location_id', $loc->id)->where('quantity', '>', 0)->exists()) {
            $this->done($row, 'duplicate', "Lot {$d['lot_number']} already has stock at {$loc->name}.", $batch->id);
            return;
        }
        try {
            $receipt = app(StockService::class)->receive($ctx->user, $loc, [[
                'item_id' => $d['item_id'], 'quantity' => $d['quantity'], 'lot_number' => $d['lot_number'], 'expiry_date' => $d['expiry_date'], 'unit_cost' => $d['unit_cost'],
            ]], ['source' => 'import', 'notes' => 'Opening stock, import #' . $ctx->import->id . ' row ' . $row->line]);
        } catch (InventoryException $e) {
            throw new RowError($e->getMessage());
        }
        $this->done($row, 'imported', "Received {$d['quantity']} into {$loc->name}.", $receipt->id);
    }

    public function summary(DataImportRow $row): string
    {
        $d = $row->data ?: [];
        if (!isset($d['item'])) return implode(' · ', array_slice(array_filter($row->raw ?? [], fn ($x) => $x !== ''), 0, 4));
        return "{$d['item']} · {$d['quantity']}" . (!empty($d['lot_number']) ? " · lot {$d['lot_number']}" : '') . (!empty($d['expiry_date']) ? " · exp {$d['expiry_date']}" : '') . (isset($d['location']) ? " · {$d['location']}" : '');
    }
}
