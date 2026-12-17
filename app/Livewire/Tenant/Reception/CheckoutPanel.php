<?php

namespace App\Livewire\Tenant\Reception;

use App\Models\Tenant\Invoice;
use App\Models\Tenant\QueueEntry;
use App\Models\Tenant\Service;
use App\Services\BillingService;
use App\Services\QueueService;
use Livewire\Component;

class CheckoutPanel extends Component
{
    protected $listeners = ['open-checkout' => 'openForEvent'];

    public bool   $open         = false;
    public ?int   $queueEntryId = null;
    public string $patientName  = '';

    public ?Invoice $invoice = null;

    public string $paymentMethod  = 'cash';
    public string $amountInput    = '';   // dollars, user types e.g. "150.00"
    public string $referenceNumber = '';
    public string $errorMessage   = '';
    public bool   $paid           = false;
    public int    $otherBills     = 0;   // further unpaid bills for this visit (e.g. a follow-up bill)

    protected BillingService $billing;
    protected QueueService   $queue;

    public function boot(BillingService $billing, QueueService $queue): void
    {
        $this->billing = $billing;
        $this->queue   = $queue;
    }

    public function openForEvent(array $data): void
    {
        $this->openFor((int) $data['id'], (string) ($data['name'] ?? ''));
    }

    public function openFor(int $queueEntryId, string $patientName): void
    {
        $this->checkPermission('billing.create');

        $this->queueEntryId  = $queueEntryId;
        $this->patientName   = $patientName;
        $this->paymentMethod = 'cash';
        $this->amountInput   = '';
        $this->referenceNumber = '';
        $this->errorMessage  = '';
        $this->paid          = false;

        $entry = $this->loadEntry();
        if (!$entry) {
            return;
        }

        $user = auth()->guard('tenant')->user();

        // Put everything charged during the visit onto the bill and finalize it. Charges that came in
        // after an earlier bill was finalized land on a follow-up bill rather than altering it.
        try {
            $bills = app(\App\Billing\ChargeService::class)->billVisit(
                $user, $entry->encounter_id, \App\Billing\ChargeService::defaultConsultationId($entry->visit_type));
        } catch (\Throwable $e) {
            report($e);
            $this->errorMessage = 'The bill could not be prepared: ' . $e->getMessage();
            $this->open = true;
            return;
        }
        $this->invoice = $bills->first(fn ($b) => !$b->isDraft())
            ?? Invoice::on('tenant')->where('encounter_id', $entry->encounter_id)->whereNotIn('status', ['cancelled', 'void'])->latest('id')->first();
        $this->otherBills = max(0, $bills->reject(fn ($b) => $b->isDraft())->count() - 1);
        if (!$this->invoice) {
            $this->errorMessage = 'Nothing has been charged for this visit, and no consultation fee is set up on the price list.';
            $this->open = true;
            return;
        }

        $this->amountInput = number_format($this->invoice->amount_due / 100, 2);
        $this->open        = true;
    }

    public function collectAndClose(): void
    {
        $this->checkPermission('billing.create');

        $this->errorMessage = '';

        if (!$this->invoice) {
            $this->errorMessage = 'No invoice found.';
            return;
        }

        $amountCents = (int) round((float) str_replace(',', '', $this->amountInput) * 100);

        if ($amountCents <= 0) {
            $this->errorMessage = 'Enter a valid payment amount.';
            return;
        }

        if ($amountCents > $this->invoice->amount_due) {
            $this->errorMessage = 'Amount exceeds balance due of ' . $this->invoice->formatted_amount_due . '.';
            return;
        }

        $user  = auth()->guard('tenant')->user();
        $entry = $this->loadEntry();

        if (!$entry) {
            $this->errorMessage = 'Queue entry not found.';
            return;
        }

        try {
            $this->billing->collectPayment(
                invoice:         $this->invoice,
                amountCents:     $amountCents,
                method:          $this->paymentMethod,
                collectedBy:     $user->id,
                referenceNumber: $this->referenceNumber ?: null,
            );

            $this->invoice->refresh();

            // Transition queue entry to completed
            $next = $this->invoice->amount_due === 0
                ? Invoice::on('tenant')->where('encounter_id', $entry->encounter_id)->whereIn('status', ['finalized', 'partially_paid'])
                    ->where('amount_due', '>', 0)->orderBy('id')->first()
                : null;
            if ($next) {
                // One bill settled; move straight on to the visit's next unpaid bill.
                $this->invoice      = $next;
                $this->otherBills   = max(0, $this->otherBills - 1);
                $this->amountInput  = number_format($next->amount_due / 100, 2);
                $this->errorMessage = 'Payment recorded. This visit has another bill: ' . $next->invoice_number . '.';
            } elseif ($this->invoice->amount_due === 0) {
                $this->queue->transition($entry, QueueEntry::STATUS_COMPLETED, $user->id, 'Checkout complete');
                $this->paid = true;
            } else {
                // Partial payment — keep open, show remaining
                $this->amountInput  = number_format($this->invoice->amount_due / 100, 2);
                $this->errorMessage = 'Partial payment recorded. Balance due: ' . $this->invoice->formatted_amount_due;
            }
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function close(): void
    {
        $this->open         = false;
        $this->queueEntryId = null;
        $this->invoice      = null;
        $this->paid         = false;
        $this->errorMessage = '';

        if ($this->paid) {
            $this->dispatch('queue-updated');
        }
    }

    private function loadEntry(): ?QueueEntry
    {
        if (!$this->queueEntryId) {
            return null;
        }

        $user = auth()->guard('tenant')->user();

        return QueueEntry::on('tenant')
            ->where('branch_id', $user->branch_id)
            ->find($this->queueEntryId);
    }

    private function checkPermission(string $perm): void
    {
        if (!auth()->guard('tenant')->user()?->hasPermission($perm)) {
            abort(403);
        }
    }

    public function render()
    {
        return view('livewire.tenant.reception.checkout-panel');
    }
}
