<?php

namespace App\ClaimForms;

use App\Models\Platform\ClaimForm;
use App\Models\Platform\ClaimFormRevision;
use App\Models\Tenant\ClaimFormPrint;
use App\Models\Tenant\Invoice;
use App\Models\Tenant\User;
use App\Services\AuditService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A centre printing an insurer's claim form for one invoice.
 *
 * The form comes from TTMed's library (read only). What the centre prints stays in the centre:
 * the values and the PDF are stored in its own database and storage, never in the library.
 */
class CentreClaimForms
{
    public function __construct(private ClaimFormData $data, private ClaimFormFiller $filler, private AuditService $audit, private TenantContext $tenants) {}

    /** Forms centres can use: switched on, with a live version. */
    public static function libraryForms(): Collection
    {
        return ClaimForm::with('current')->where('is_active', true)->whereHas('current')->orderBy('insurer')->orderBy('title')->get();
    }

    /** The library form whose insurer name matches the centre's name for the insurer, if any. */
    public static function suggest(string $providerName, Collection $forms): ?ClaimForm
    {
        $name = mb_strtolower(trim($providerName));
        if ($name === '') return null;
        return $forms->first(function ($f) use ($name) {
            $first = mb_strtolower(strtok(trim($f->insurer), ' ') ?: '');
            return mb_strlen($first) >= 3 && str_contains($name, $first);
        });
    }

    /** The form linked to the invoice's insurer (the invoice's own, else the patient's). */
    public function formFor(Invoice $invoice): ?ClaimForm
    {
        $provider = $invoice->insuranceProvider ?? $invoice->patient?->insuranceProvider;
        if (!$provider?->claim_form_id) return null;
        return ClaimForm::with('current')->where('is_active', true)->whereHas('current')->find($provider->claim_form_id);
    }

    /** @return array{revision: ClaimFormRevision, values: array} */
    public function prepare(Invoice $invoice, ClaimForm $form): array
    {
        $rev = $form->current ?? throw new ClaimFormException('This form has no live version at the moment.');
        return ['revision' => $rev, 'values' => ClaimFormFiller::prepare($rev->fields ?? [], $this->data->forInvoice($invoice))];
    }

    public function print(User $user, Invoice $invoice, ClaimForm $form, int $revisionId, array $values): ClaimFormPrint
    {
        if ($invoice->status === 'cancelled') throw new ClaimFormException('This invoice was cancelled.');
        $rev = $form->current;
        if (!$rev || $rev->id !== $revisionId) {
            throw new ClaimFormException('A newer version of this form went live while you were filling it in. Reload the page to use it.');
        }
        $clean = ClaimFormFiller::clean($rev->fields ?? [], $values);
        $pdf = $this->filler->render($rev, $clean);
        $code = $this->tenants->get()?->code ?? throw new \RuntimeException('No medical centre context.');
        $path = "tenants/{$code}/claim-forms/{$invoice->id}/" . Str::random(32) . '.pdf';
        Storage::disk('local')->put($path, $pdf);
        $printed = ClaimFormPrint::create([
            'invoice_id' => $invoice->id, 'patient_id' => $invoice->patient_id,
            'insurance_provider_id' => $invoice->insurance_provider_id ?? $invoice->patient?->insurance_provider_id,
            'claim_form_id' => $form->id, 'revision_id' => $rev->id, 'form_title' => mb_substr($form->name(), 0, 200), 'revision_label' => $rev->revision_label,
            'values' => $clean, 'file_path' => $path, 'file_hash' => hash('sha256', $pdf), 'printed_by' => $user->id,
        ]);
        $this->audit->logTenant('insurance.claim_form_printed', 'Patient', $invoice->patient_id, null,
            ['invoice' => $invoice->invoice_number, 'form' => $form->name(), 'version' => $rev->revision_label, 'print' => $printed->id],
            "Claim form printed: {$form->name()} ({$rev->revision_label}) for {$invoice->invoice_number}");
        return $printed;
    }
}
