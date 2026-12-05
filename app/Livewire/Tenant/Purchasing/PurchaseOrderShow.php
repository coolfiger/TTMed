<?php

namespace App\Livewire\Tenant\Purchasing;

use App\Inventory\InventoryException;
use App\Inventory\InventoryImporter;
use App\Models\Tenant\InventoryLocation;
use App\Models\Tenant\InventoryReceipt;
use App\Models\Tenant\PurchaseOrder;
use App\Purchasing\PurchasingException;
use App\Purchasing\PurchasingService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app-workspace')]
class PurchaseOrderShow extends Component
{
    public int $orderId;
    public string $note = '';
    public string $flash = '';
    public string $error = '';

    public bool $receiving = false;
    public array $rcv = [];
    public array $rh = [];

    public function mount(int $id): void
    {
        abort_unless($this->user()?->hasPermission('purchasing.view'), 403);
        $this->orderId = PurchaseOrder::on('tenant')->findOrFail($id)->id;
        $this->flash = (string) session('message', '');
    }

    private function user() { return Auth::guard('tenant')->user(); }
    private function po(): PurchaseOrder { return PurchaseOrder::on('tenant')->with(['lines.item', 'location'])->findOrFail($this->orderId); }

    private function act(callable $fn, string $ok): void
    {
        $this->reset('flash', 'error');
        try {
            $fn();
            $this->flash = $ok;
            $this->note = '';
        } catch (PurchasingException|InventoryException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function submit(PurchasingService $s): void
    {
        $status = null;
        $this->act(function () use ($s, &$status) { $status = $s->submit($this->user(), $this->po())->status; }, '');
        if ($status) $this->flash = $status === 'approved' ? 'Submitted and approved (within the approval limit).' : 'Sent for approval.';
    }

    public function approve(PurchasingService $s): void { $this->act(fn () => $s->approve($this->user(), $this->po(), $this->note ?: null), 'Order approved.'); }
    public function reject(PurchasingService $s): void { $this->act(fn () => $s->reject($this->user(), $this->po(), $this->note), 'Sent back to draft.'); }
    public function markOrdered(PurchasingService $s): void { $this->act(fn () => $s->markOrdered($this->user(), $this->po(), $this->note ?: null), 'Marked as ordered.'); }
    public function cancel(PurchasingService $s): void { $this->act(fn () => $s->cancel($this->user(), $this->po(), $this->note), 'Order cancelled.'); }
    public function closeShort(PurchasingService $s): void { $this->act(fn () => $s->closeShort($this->user(), $this->po(), $this->note), 'Order closed. Undelivered quantities were cancelled.'); }

    public function startReceiving(): void
    {
        if (!$this->user()->hasPermission('purchasing.receive')) return;
        $po = $this->po();
        $this->rcv = [];
        foreach ($po->lines as $l) {
            if ($l->outstanding() <= 0) continue;
            $this->rcv[$l->id] = [['qty' => '', 'lot' => '', 'expiry' => '', 'cost' => number_format($l->unit_cost / 100, 2, '.', ''), 'note' => '']];
        }
        $this->rh = ['invoice' => '', 'invoice_total' => '', 'received_on' => today()->toDateString(), 'location_id' => $po->location_id, 'notes' => ''];
        $this->receiving = true;
        $this->reset('flash', 'error');
    }

    public function fillAll(): void
    {
        foreach ($this->po()->lines as $l) {
            if (isset($this->rcv[$l->id]) && count($this->rcv[$l->id]) === 1) $this->rcv[$l->id][0]['qty'] = (string) $l->outstanding();
        }
    }

    public function splitLot(int $lineId): void
    {
        if (!isset($this->rcv[$lineId])) return;
        $first = $this->rcv[$lineId][0];
        $this->rcv[$lineId][] = ['qty' => '', 'lot' => '', 'expiry' => '', 'cost' => $first['cost'], 'note' => ''];
    }

    public function removeLot(int $lineId, int $i): void
    {
        if (isset($this->rcv[$lineId][$i]) && count($this->rcv[$lineId]) > 1) {
            unset($this->rcv[$lineId][$i]);
            $this->rcv[$lineId] = array_values($this->rcv[$lineId]);
        }
    }

    public function receive(PurchasingService $s): void
    {
        $this->reset('flash', 'error');
        try {
            $entries = [];
            foreach ($this->rcv as $lineId => $lots) {
                foreach ($lots as $lot) {
                    if (trim((string) $lot['qty']) === '' || (int) $lot['qty'] === 0) continue;
                    if (!ctype_digit((string) $lot['qty'])) throw new PurchasingException('Quantities must be whole numbers.');
                    $entries[] = ['po_line_id' => (int) $lineId, 'quantity' => (int) $lot['qty'], 'lot_number' => trim($lot['lot']),
                        'expiry_date' => InventoryImporter::expiry($lot['expiry']), 'unit_cost' => InventoryImporter::money((string) $lot['cost']), 'note' => trim($lot['note']) ?: null];
                }
            }
            $receipt = $s->receive($this->user(), $this->po(), $entries, [
                'supplier_invoice_number' => $this->rh['invoice'], 'supplier_invoice_total' => InventoryImporter::money((string) $this->rh['invoice_total']),
                'received_on' => $this->rh['received_on'], 'location_id' => $this->rh['location_id'], 'notes' => $this->rh['notes'],
            ]);
            $this->receiving = false;
            $this->flash = "Received into stock (receipt #{$receipt->id}, " . number_format($receipt->total_cost / 100, 2) . ' at cost).';
        } catch (PurchasingException|InventoryException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function render()
    {
        $po = PurchaseOrder::on('tenant')->with(['supplier', 'location.branch:id,name', 'lines.item', 'creator:id,name', 'approver:id,name', 'events.user:id,name'])->findOrFail($this->orderId);
        $u = $this->user();
        return view('livewire.tenant.purchasing.purchase-order-show', [
            'po' => $po,
            'receipts' => InventoryReceipt::on('tenant')->with(['lines.item:id,name,unit', 'receiver:id,name', 'location:id,name'])->where('purchase_order_id', $po->id)->latest('id')->get(),
            'locations' => InventoryLocation::on('tenant')->with('branch:id,name')->where('is_active', true)->orderBy('branch_id')->orderBy('sort_order')->get(),
            'can' => [
                'create' => $u->hasPermission('purchasing.create'), 'approve' => $u->hasPermission('purchasing.approve'),
                'receive' => $u->hasPermission('purchasing.receive'),
                'selfRaised' => (int) $po->created_by === (int) $u->id || (int) $po->submitted_by === (int) $u->id,
            ],
        ]);
    }
}
