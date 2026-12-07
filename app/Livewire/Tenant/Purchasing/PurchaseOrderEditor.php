<?php

namespace App\Livewire\Tenant\Purchasing;

use App\Inventory\InventoryAlerts;
use App\Inventory\InventoryImporter;
use App\Inventory\InventoryException;
use App\Models\Tenant\InventoryItem;
use App\Models\Tenant\InventoryLocation;
use App\Models\Tenant\InventorySupplier;
use App\Models\Tenant\PurchaseOrder;
use App\Purchasing\PurchasingException;
use App\Purchasing\PurchasingService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app-workspace')]
class PurchaseOrderEditor extends Component
{
    public ?int $orderId = null;
    public string $poNumber = '';
    #[Url(as: 'supplier')] public ?int $supplierParam = null;

    public array $h = [];
    public array $lines = [];
    public string $error = '';

    public function mount(?int $id = null): void
    {
        $u = Auth::guard('tenant')->user();
        abort_unless($u?->hasPermission('purchasing.create'), 403);
        $loc = InventoryLocation::on('tenant')->where('is_active', true)
            ->when($u->branch_id, fn ($q) => $q->orderByRaw('CASE WHEN branch_id = ? THEN 0 ELSE 1 END', [$u->branch_id]))
            ->orderByRaw("CASE WHEN type = 'store' THEN 0 ELSE 1 END")->orderBy('id')->first();
        $this->h = ['supplier_id' => $this->supplierParam ?: '', 'location_id' => $loc?->id, 'order_date' => today()->toDateString(),
            'expected_date' => '', 'supplier_reference' => '', 'notes' => '', 'internal_notes' => '', 'shipping' => '0.00'];

        if ($id) {
            $po = PurchaseOrder::on('tenant')->with('lines.item')->findOrFail($id);
            abort_unless($po->isEditable(), 403, 'Only draft orders can be edited.');
            $this->orderId = $po->id;
            $this->poNumber = $po->po_number;
            $this->h = ['supplier_id' => $po->supplier_id, 'location_id' => $po->location_id, 'order_date' => $po->order_date->toDateString(),
                'expected_date' => $po->expected_date?->toDateString() ?? '', 'supplier_reference' => $po->supplier_reference ?? '',
                'notes' => $po->notes ?? '', 'internal_notes' => $po->internal_notes ?? '', 'shipping' => number_format($po->shipping / 100, 2, '.', '')];
            foreach ($po->lines as $l) {
                $mult = $l->order_unit === 'pack' ? max(1, $l->pack_size) : 1;
                $this->lines[] = ['item' => $l->item->code . ' — ' . $l->item->name, 'order_unit' => $l->order_unit,
                    'quantity' => (string) intdiv($l->quantity, $mult), 'price' => number_format(round($l->line_total / max(1, intdiv($l->quantity, $mult))) / 100, 2, '.', ''),
                    'vat_rate' => (string) (float) $l->vat_rate];
            }
        } else {
            $this->updatedHSupplierId();
        }
        if (!$this->lines) $this->addLine();
    }

    public function updatedHSupplierId(): void
    {
        $s = $this->h['supplier_id'] ? InventorySupplier::on('tenant')->find($this->h['supplier_id']) : null;
        if ($s?->lead_time_days && $this->h['order_date']) {
            $this->h['expected_date'] = \Carbon\Carbon::parse($this->h['order_date'])->addDays($s->lead_time_days)->toDateString();
        }
    }

    public function addLine(): void
    {
        $this->lines[] = ['item' => '', 'order_unit' => 'pack', 'quantity' => '', 'price' => '', 'vat_rate' => '0'];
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
        return $code === '' ? null : InventoryItem::on('tenant')->where('is_active', true)->where(fn ($q) => $q->where('code', strtoupper($code))->orWhere('barcode', $code))->first();
    }

    /** Choosing an item fills in the order unit, last price and usual VAT. */
    public function updatedLines($value, $key): void
    {
        [$i, $field] = explode('.', $key) + [null, null];
        if ($field === 'item' && ($item = $this->itemFor((string) $value))) {
            $this->lines[$i]['order_unit'] = $item->pack_size > 1 ? 'pack' : 'unit';
            $this->fillPrice($i, $item);
            $this->lines[$i]['vat_rate'] = (string) app(\App\Inventory\InventorySettings::class)->defaultVat($item->item_type);
        }
        if ($field === 'order_unit' && ($item = $this->itemFor($this->lines[$i]['item']))) $this->fillPrice($i, $item);
    }

    private function fillPrice(int $i, InventoryItem $item): void
    {
        $mult = $this->lines[$i]['order_unit'] === 'pack' ? max(1, $item->pack_size) : 1;
        $this->lines[$i]['price'] = number_format($item->unit_cost * $mult / 100, 2, '.', '');
    }

    /** Add every item at or below its reorder level (for the chosen supplier, if its items are linked). */
    public function addReorderItems(InventoryAlerts $alerts): void
    {
        $a = $alerts->compute();
        $ids = array_unique(array_merge(array_column($a['low'], 'item_id'), array_column($a['out'], 'item_id')));
        $items = InventoryItem::on('tenant')->whereIn('id', $ids ?: [0])
            ->when($this->h['supplier_id'], fn ($q) => $q->where(fn ($q) => $q->where('supplier_id', $this->h['supplier_id'])->orWhereNull('supplier_id')))->get();
        $have = array_map(fn ($l) => strtoupper(trim(explode(' — ', $l['item'])[0])), $this->lines);
        $this->lines = array_values(array_filter($this->lines, fn ($l) => trim($l['item']) !== ''));
        $added = 0;
        foreach ($items as $item) {
            if (in_array($item->code, $have, true)) continue;
            $pack = $item->pack_size > 1;
            $need = max(1, (int) $item->reorder_quantity);
            $this->lines[] = ['item' => $item->code . ' — ' . $item->name, 'order_unit' => $pack ? 'pack' : 'unit',
                'quantity' => (string) ($pack ? (int) ceil($need / $item->pack_size) : $need),
                'price' => number_format($item->unit_cost * ($pack ? $item->pack_size : 1) / 100, 2, '.', ''),
                'vat_rate' => (string) app(\App\Inventory\InventorySettings::class)->defaultVat($item->item_type)];
            $added++;
        }
        if (!$this->lines) $this->addLine();
        $this->error = $added ? '' : 'Nothing is below its reorder level' . ($this->h['supplier_id'] ? ' for this supplier.' : '.');
    }

    public function save(PurchasingService $svc, bool $submit = false)
    {
        $this->error = '';
        $u = Auth::guard('tenant')->user();
        try {
            $lines = [];
            foreach ($this->lines as $n => $l) {
                if (trim($l['item']) === '' && trim((string) $l['quantity']) === '') continue;
                $item = $this->itemFor($l['item']) ?? throw new PurchasingException('Line ' . ($n + 1) . ': choose an item from the list.');
                if (!ctype_digit((string) $l['quantity'])) throw new PurchasingException('Line ' . ($n + 1) . ': quantity must be a whole number.');
                $price = InventoryImporter::money((string) $l['price']) ?? throw new PurchasingException('Line ' . ($n + 1) . ': enter a price.');
                $lines[] = ['item_id' => $item->id, 'order_unit' => $l['order_unit'], 'quantity' => (int) $l['quantity'], 'unit_cost' => $price, 'vat_rate' => (float) $l['vat_rate']];
            }
            $header = $this->h;
            $header['shipping'] = InventoryImporter::money((string) $this->h['shipping']) ?? 0;
            $po = $svc->save($u, $this->orderId ? PurchaseOrder::on('tenant')->findOrFail($this->orderId) : null, $header, $lines);
            if ($submit) $po = $svc->submit($u, $po);
        } catch (PurchasingException|InventoryException $e) {
            $this->error = $e->getMessage();
            return null;
        }
        session()->flash('message', $submit
            ? ($po->status === 'approved' ? "{$po->po_number} submitted and approved (within the approval limit)." : "{$po->po_number} sent for approval.")
            : "{$po->po_number} saved as a draft.");
        return $this->redirectRoute('tenant.purchasing.show', $po->id, navigate: false);
    }

    public function saveAndSubmit(PurchasingService $svc)
    {
        return $this->save($svc, true);
    }

    public function render(PurchasingService $svc)
    {
        $subtotal = $vat = 0;
        foreach ($this->lines as $l) {
            $q = ctype_digit((string) $l['quantity']) ? (int) $l['quantity'] : 0;
            $p = is_numeric($l['price']) ? (float) $l['price'] : 0;
            $subtotal += $q * $p;
            $vat += $q * $p * ((float) $l['vat_rate']) / 100;
        }
        $shipping = is_numeric($this->h['shipping']) ? (float) $this->h['shipping'] : 0;
        return view('livewire.tenant.purchasing.purchase-order-editor', [
            'suppliers' => InventorySupplier::on('tenant')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'supplier_number']),
            'locations' => InventoryLocation::on('tenant')->with('branch:id,name')->where('is_active', true)->orderBy('branch_id')->orderBy('sort_order')->get(),
            'items' => InventoryItem::on('tenant')->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'strength', 'unit', 'pack_size', 'pack_unit', 'supplier_id']),
            'totals' => ['subtotal' => $subtotal, 'vat' => $vat, 'shipping' => $shipping, 'total' => $subtotal + $vat + $shipping],
            'limit' => $svc->approvalLimit() / 100,
            'vatRates' => app(\App\Inventory\InventorySettings::class)->vatRates(),
        ]);
    }
}
