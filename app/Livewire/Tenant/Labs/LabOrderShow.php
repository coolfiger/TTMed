<?php

namespace App\Livewire\Tenant\Labs;

use App\Labs\LabException;
use App\Labs\LabResults;
use App\Labs\LabWorkflow;
use App\Models\Tenant\LabOrder;
use App\Models\Tenant\LabPartner;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/** One lab order: its progress, entering results, the lab's report, the doctor's review. */
#[Layout('layouts.app-workspace')]
class LabOrderShow extends Component
{
    use WithFileUploads;

    #[Locked] public int $orderId;
    public array $values = [];
    public string $performingLab = '';
    public string $amendReason = '';
    public bool $amending = false;
    public $report = null;
    public string $reviewNote = '';
    public string $partnerId = '';
    public string $message = '';
    public string $error = '';

    private function user()
    {
        return Auth::guard('tenant')->user();
    }

    public function mount(int $id): void
    {
        $u = $this->user();
        abort_unless($u && (LabWorkflow::canOrder($u) || LabWorkflow::canCollect($u) || LabResults::canEnter($u) || LabResults::canReview($u)), 403);
        $order = LabOrder::on('tenant')->findOrFail($id);
        $this->orderId = $order->id;
        $this->load($order);
    }

    private function order(): LabOrder
    {
        return LabOrder::on('tenant')->with(['items.test', 'items.panel.tests', 'results', 'attachments', 'patient', 'orderedBy:id,name', 'partner:id,name', 'reviewedBy:id,name'])->findOrFail($this->orderId);
    }

    private function load(LabOrder $order): void
    {
        $this->values = [];
        foreach (app(LabResults::class)->rows($order) as $r) {
            $this->values[$r['key']] = ['value' => (string) ($r['result']?->value ?? ''), 'unit' => (string) ($r['result']?->value_unit ?? $r['test']?->unit ?? ''),
                'notes' => (string) ($r['result']?->interpretation_notes ?? ''), 'flag' => ''];
        }
        $this->performingLab = (string) ($order->results->first()?->performing_lab ?? $order->partner?->name ?? '');
        $this->partnerId = (string) ($order->partner_id ?? '');
    }

    private function run(callable $fn, string $ok): void
    {
        $this->reset('message', 'error');
        try {
            $fn();
            $this->message = $ok;
        } catch (LabException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function saveResults(LabResults $results): void
    {
        $this->validate(['values.*.value' => 'nullable|string|max:500', 'values.*.notes' => 'nullable|string|max:2000', 'performingLab' => 'nullable|string|max:150']);
        $this->run(function () use ($results) {
            $n = $results->enter($this->user(), $this->order(), $this->values, $this->performingLab, $this->amending ? $this->amendReason : null);
            if (!$n) throw new LabException('Nothing to save: type at least one result, or change one.');
            $this->amending = false;
            $this->amendReason = '';
            $this->load($this->order());
        }, 'Results saved.');
    }

    public function uploadReport(LabResults $results): void
    {
        $this->validate(['report' => 'required|file|max:10240|mimes:pdf,jpg,jpeg,png'], ['report.mimes' => 'Upload the report as a PDF, JPG or PNG.']);
        $this->run(function () use ($results) {
            $results->attach($this->user(), $this->order(), $this->report);
            $this->report = null;
        }, 'Lab report added.');
    }

    public function markComplete(LabResults $results): void
    {
        $this->run(fn () => $results->markComplete($this->user(), $this->order()), 'Marked complete. It is now waiting for the doctor\'s review.');
    }

    public function review(LabResults $results): void
    {
        $this->validate(['reviewNote' => 'nullable|string|max:2000']);
        $this->run(fn () => $results->review($this->user(), $this->order(), $this->reviewNote), 'Reviewed.');
    }

    public function collect(LabWorkflow $labs): void
    {
        $this->run(fn () => $labs->collect($this->user(), $this->order()), 'Specimen recorded as taken. The tests have been charged.');
    }

    public function send(LabWorkflow $labs): void
    {
        $this->run(fn () => $labs->send($this->user(), $this->order(), $this->partnerId !== '' ? (int) $this->partnerId : null), 'Marked as sent to the lab.');
    }

    public function render(LabResults $results)
    {
        $order = $this->order();
        $u = $this->user();
        return view('livewire.tenant.labs.lab-order-show', [
            'order' => $order, 'rows' => $results->rows($order), 'stage' => LabWorkflow::stage($order),
            'overdue' => LabResults::isOverdue($order),
            'canEnter' => LabResults::canEnter($u) && !in_array($order->status, ['pending', 'cancelled'], true),
            'canReview' => LabResults::canReview($u) && in_array($order->status, ['results_received', 'partial_results'], true),
            'canCollect' => LabWorkflow::canCollect($u),
            'partners' => LabPartner::on('tenant')->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'reviewed' => $order->status === 'results_reviewed',
        ]);
    }
}
