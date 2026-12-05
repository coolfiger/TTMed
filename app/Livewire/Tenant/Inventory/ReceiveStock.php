<?php

namespace App\Livewire\Tenant\Inventory;

use App\Inventory\InventoryException;
use App\Inventory\InventoryImporter;
use App\Inventory\StockService;
use App\Livewire\Tenant\Inventory\Concerns\InventoryContext;
use App\Models\Tenant\InventoryItem;
use App\Models\Tenant\InventoryReceipt;
use App\Models\Tenant\InventorySupplier;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Inventory masters receive deliveries, typed in line by line or uploaded as a spreadsheet. */
class ReceiveStock extends Component
{
    use InventoryContext, WithFileUploads;

    public int $branchId = 0;
    public string $mode = 'manual';

    public ?int $locationId = null;
    public ?int $supplierId = null;
    public string $invoice = '';
    public string $receivedOn = '';
    public string $notes = '';
    public array $lines = [];

    public $file = null;
    public ?array $preview = null;
    public string $csv = '';

    public function mount(int $branchId = 0): void
    {
        abort_unless($this->user()->hasPermission('inventory.manage'), 403);
        $this->branchId = $branchId;
        $this->locationId = $this->locations($branchId)->first()?->id;
        $this->receivedOn = today()->toDateString();
        $this->addLine();
    }

    public function addLine(): void
    {
        $this->lines[] = ['item' => '', 'per' => 'unit', 'qty' => '', 'lot' => '', 'expiry' => '', 'cost' => ''];
    }

    public function removeLine(int $i): void
    {
        unset($this->lines[$i]);
        $this->lines = array_values($this->lines);
        if (!$this->lines) $this->addLine();
    }

    private function itemFor(string $label): ?InventoryItem
    {
        $code = trim(explode(' — ', $label)[0]);
        return $code === '' ? null : InventoryItem::on('tenant')->where('is_active', true)
            ->where(fn ($q) => $q->where('code', strtoupper($code))->orWhere('barcode', $code))->first();
    }

    /** Fill unit cost and show whether lot/expiry are needed once an item is chosen. */
    public function updatedLines($value, $key): void
    {
        [$i, $field] = explode('.', $key) + [null, null];
        if ($field === 'item' && ($item = $this->itemFor((string) $value)) && $this->lines[$i]['cost'] === '') {
            $this->lines[$i]['cost'] = number_format($item->unit_cost / 100, 2, '.', '');
        }
    }

    public function save(StockService $svc): void
    {
        $this->reset('flash', 'flashError');
        $this->validate(['locationId' => 'required|integer', 'receivedOn' => 'required|date|before_or_equal:today', 'invoice' => 'nullable|string|max:60', 'notes' => 'nullable|string|max:500'],
            [], ['locationId' => 'location', 'receivedOn' => 'date received']);
        $out = [];
        foreach ($this->lines as $n => $l) {
            if (trim($l['item']) === '' && trim((string) $l['qty']) === '') continue;
            $row = $n + 1;
            $item = $this->itemFor($l['item']);
            if (!$item) { $this->flashError = "Line {$row}: choose an item from the list."; return; }
            if (!ctype_digit((string) $l['qty']) || (int) $l['qty'] <= 0) { $this->flashError = "Line {$row}: enter a whole-number quantity."; return; }
            try {
                $expiry = InventoryImporter::expiry($l['expiry']);
                $cost = InventoryImporter::money((string) $l['cost']);
            } catch (InventoryException $e) {
                $this->flashError = "Line {$row}: " . $e->getMessage();
                return;
            }
            $mult = $l['per'] === 'pack' ? max(1, (int) $item->pack_size) : 1;
            $out[] = ['item_id' => $item->id, 'quantity' => (int) $l['qty'] * $mult, 'lot_number' => trim($l['lot']), 'expiry_date' => $expiry,
                'unit_cost' => $cost ?? (int) $item->unit_cost];
        }
        if (!$out) { $this->flashError = 'Add at least one item.'; return; }
        $receipt = null;
        if ($this->attempt(function () use ($svc, $out, &$receipt) {
            $receipt = $svc->receive($this->user(), $this->location((int) $this->locationId), $out, $this->header());
        }, 'Saved.')) {
            $this->flash = "Received {$receipt->line_count} line(s), total " . number_format($receipt->total_cost / 100, 2) . '.';
            $this->lines = [];
            $this->addLine();
            $this->invoice = $this->notes = '';
        }
    }

    private function header(): array
    {
        $sup = $this->supplierId ? InventorySupplier::on('tenant')->find($this->supplierId)?->id : null;
        return ['supplier_id' => $sup, 'invoice_number' => trim($this->invoice) ?: null, 'received_on' => $this->receivedOn, 'notes' => trim($this->notes) ?: null];
    }

    public function updatedFile(InventoryImporter $imp): void
    {
        $this->reset('flash', 'flashError', 'preview');
        $this->validate(['file' => 'required|file|max:5120|mimes:csv,txt']);
        $this->csv = file_get_contents($this->file->getRealPath());
        try {
            $this->preview = $imp->previewStock($this->user(), $this->csv);
        } catch (InventoryException $e) {
            $this->flashError = $e->getMessage();
        }
    }

    public function commitUpload(InventoryImporter $imp): void
    {
        $this->validate(['locationId' => 'required|integer', 'receivedOn' => 'required|date|before_or_equal:today']);
        $receipt = null;
        if ($this->attempt(function () use ($imp, &$receipt) {
            $receipt = $imp->commitStock($this->user(), $this->csv, $this->location((int) $this->locationId), $this->header());
        }, 'Saved.')) {
            $this->flash = "Uploaded {$receipt->line_count} line(s), total " . number_format($receipt->total_cost / 100, 2) . '.';
            $this->reset('file', 'preview', 'csv');
        }
    }

    public function render()
    {
        return view('livewire.tenant.inventory.receive-stock', [
            'locs' => $this->locations($this->branchId),
            'suppliers' => InventorySupplier::on('tenant')->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'items' => InventoryItem::on('tenant')->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'strength', 'unit', 'pack_size', 'pack_unit', 'item_type', 'track_expiry', 'is_controlled']),
            'recent' => InventoryReceipt::on('tenant')->with(['supplier:id,name', 'location:id,name', 'receiver:id,name'])
                ->when($this->branchId, fn ($q) => $q->where('branch_id', $this->branchId))->latest('id')->limit(10)->get(),
        ]);
    }
}
