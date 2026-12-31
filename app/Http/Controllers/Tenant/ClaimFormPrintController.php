<?php

namespace App\Http\Controllers\Tenant;

use App\ClaimForms\ClaimFormData;
use App\Http\Controllers\Controller;
use App\Models\Tenant\ClaimFormPrint;
use App\Models\Tenant\Invoice;
use App\Services\AuditService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/** Printed claim forms (from this centre's own storage) and the claim summary sheet. */
class ClaimFormPrintController extends Controller
{
    public function view(int $print, AuditService $audit)
    {
        $p = ClaimFormPrint::on('tenant')->findOrFail($print);
        abort_unless(Storage::disk('local')->exists($p->file_path), 404);
        $audit->logTenant('insurance.claim_form_viewed', 'Patient', $p->patient_id, null, ['print' => $p->id]);
        return response(Storage::disk('local')->get($p->file_path), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Claim-form-' . $p->id . '.pdf"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** One page with everything an insurer asks for, to attach to a form TTMed doesn't have. */
    public function summary(int $invoice, ClaimFormData $data, AuditService $audit)
    {
        $inv = Invoice::on('tenant')->with(['patient.insuranceProvider', 'insuranceProvider', 'items', 'branch'])->findOrFail($invoice);
        $audit->logTenant('insurance.claim_summary_printed', 'Patient', $inv->patient_id, null, ['invoice' => $inv->invoice_number]);
        $pdf = Pdf::loadView('pdf.claim-summary', ['invoice' => $inv, 'd' => $data->forInvoice($inv)])->setPaper('a4');
        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Claim-summary-' . $inv->invoice_number . '.pdf"', 'Cache-Control' => 'private, no-store']);
    }
}
