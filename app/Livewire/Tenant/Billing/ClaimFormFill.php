<?php

namespace App\Livewire\Tenant\Billing;

use App\ClaimForms\CentreClaimForms;
use App\ClaimForms\ClaimFormException;
use App\Models\Platform\ClaimForm;
use App\Models\Tenant\ClaimFormPrint;
use App\Models\Tenant\Invoice;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Fill in an insurer's claim form from an invoice, check it, and print it. */
#[Layout('layouts.app-workspace')]
class ClaimFormFill extends Component
{
    #[Locked] public int $invoiceId;
    #[Locked] public ?int $formId = null;
    #[Locked] public ?int $revisionId = null;
    public array $values = [];
    public string $message = '';
    public string $error = '';
    public ?int $printedId = null;

    public function mount(int $invoiceId, CentreClaimForms $svc): void
    {
        $invoice = Invoice::on('tenant')->with('patient.insuranceProvider', 'insuranceProvider')->findOrFail($invoiceId);
        $this->invoiceId = $invoice->id;
        if ($form = $svc->formFor($invoice)) $this->load($form, $svc);
    }

    private function invoice(): Invoice
    {
        return Invoice::on('tenant')->with('patient.insuranceProvider', 'insuranceProvider')->findOrFail($this->invoiceId);
    }

    private function load(ClaimForm $form, CentreClaimForms $svc): void
    {
        $p = $svc->prepare($this->invoice(), $form);
        $this->formId = $form->id;
        $this->revisionId = $p['revision']->id;
        $this->values = collect($p['values'])->map(fn ($v) => is_array($v) ? implode("\n", $v) : $v)->all();
    }

    public function choose(int $id, CentreClaimForms $svc): void
    {
        $form = CentreClaimForms::libraryForms()->firstWhere('id', $id);
        abort_unless($form, 404);
        $this->reset('message', 'error', 'printedId');
        $this->load($form, $svc);
    }

    public function refill(CentreClaimForms $svc): void
    {
        if ($this->formId && ($form = CentreClaimForms::libraryForms()->firstWhere('id', $this->formId))) $this->load($form, $svc);
        $this->message = 'Filled in again from the visit.';
    }

    public function print(CentreClaimForms $svc): void
    {
        $this->reset('message', 'error');
        $form = CentreClaimForms::libraryForms()->firstWhere('id', $this->formId);
        if (!$form) {
            $this->error = 'This form is no longer available.';
            return;
        }
        try {
            $printed = $svc->print(Auth::guard('tenant')->user(), $this->invoice(), $form, (int) $this->revisionId, $this->values);
        } catch (ClaimFormException $e) {
            $this->error = $e->getMessage();
            return;
        }
        $this->printedId = $printed->id;
        $this->message = 'Printed and saved with this invoice.';
        $this->js('window.open(' . json_encode(route('tenant.claim-forms.view', $printed->id)) . ', "_blank")');
    }

    public function render()
    {
        $invoice = $this->invoice();
        $form = $this->formId ? ClaimForm::with('current')->find($this->formId) : null;
        $rev = $form?->current;
        $fields = collect($rev?->fields ?? [])->reject(fn ($f) => $f['type'] === 'static')
            ->sortBy(fn ($f) => sprintf('%03d-%06.4f-%06.4f', $f['page'], $f['y'], $f['x']))->values();
        return view('livewire.tenant.billing.claim-form-fill', [
            'invoice' => $invoice,
            'form' => $form,
            'rev' => $rev,
            'stale' => $rev && $this->revisionId !== $rev->id,
            'fields' => $fields,
            'library' => CentreClaimForms::libraryForms(),
            'provider' => $invoice->insuranceProvider ?? $invoice->patient?->insuranceProvider,
            'prints' => ClaimFormPrint::on('tenant')->with('printedBy:id,name')->where('invoice_id', $invoice->id)->latest('id')->get(),
        ]);
    }
}
