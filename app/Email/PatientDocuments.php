<?php

namespace App\Email;

use App\Models\Tenant\EncounterInstruction;
use App\Models\Tenant\ImagingReport;
use App\Models\Tenant\Invoice;
use App\Models\Tenant\LabOrder;
use App\Models\Tenant\Patient;
use App\Models\Tenant\Prescription;
use App\Services\CentreSettingsService;
use App\Services\DocumentTemplateService;
use App\Tenancy\TenantContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;

/**
 * Builds the PDF for each kind of document a centre can email to a patient.
 *
 * Prescriptions are sent exactly as issued: the stored PDF is attached, never rebuilt, so the
 * signed document the patient receives is the one on file. The others are rendered when sent.
 */
class PatientDocuments
{
    /** type => [label, permissions (any one is enough)] */
    public const TYPES = [
        'invoice' => ['Invoice', ['billing.view', 'billing.create']],
        'prescription' => ['Prescription', ['prescriptions.email', 'prescriptions.view']],
        'lab_report' => ['Lab results', ['lab.results.enter', 'lab.orders.create', 'encounters.view']],
        'imaging_report' => ['Imaging report', ['encounters.view', 'imaging.review']],
        'instructions' => ['Care instructions', ['encounters.view', 'billing.create']],
    ];

    public function __construct(private CentreSettingsService $settings, private TenantContext $tenants) {}

    public static function label(string $type): string
    {
        return self::TYPES[$type][0] ?? 'Document';
    }

    /**
     * @return array{patient: Patient, encounter_id: ?int, filename: string, pdf: string, title: string}
     * @throws EmailException when the document can't be sent
     */
    public function build(string $type, int $id): array
    {
        return match ($type) {
            'invoice' => $this->invoice($id),
            'prescription' => $this->prescription($id),
            'lab_report' => $this->labReport($id),
            'imaging_report' => $this->imagingReport($id),
            'instructions' => $this->instructions($id),
            default => throw new EmailException('This kind of document can\'t be emailed.'),
        };
    }

    /** The patient's email on file for a document, to fill in the "To" box. Cheap: no PDF is built. */
    public function patientEmail(string $type, int $id): ?string
    {
        $db = DB::connection('tenant');
        $pid = match ($type) {
            'invoice' => $db->table('invoices')->where('id', $id)->value('patient_id'),
            'prescription' => $db->table('prescriptions')->where('id', $id)->value('patient_id'),
            'lab_report' => $db->table('lab_orders')->where('id', $id)->value('patient_id'),
            'imaging_report' => $db->table('imaging_reports')->where('id', $id)->value('patient_id'),
            'instructions' => $db->table('encounter_instructions')->where('encounter_id', $id)->value('patient_id'),
            default => null,
        };
        return $pid ? $db->table('patients')->where('id', $pid)->value('email') : null;
    }

    private function money(int $cents): string
    {
        return ($this->settings->get('currency', 'TTD') === 'TTD' ? 'TT$' : $this->settings->get('currency', 'TTD') . ' ') . number_format($cents / 100, 2);
    }

    private function centreTokens(?int $branchId): array
    {
        $b = $branchId ? DB::connection('tenant')->table('branches')->find($branchId) : null;
        $name = trim((string) $this->settings->get('centre_name', '')) ?: ($this->tenants->get()?->name ?? 'Medical centre');
        return [
            'branch_name' => $b->name ?? $name,
            'branch_address' => $b->address ?? (string) $this->settings->get('centre_address', ''),
            'branch_phone' => \App\Support\PhoneNumber::display($b->phone ?? (string) $this->settings->get('centre_phone', '')),
            'branch_email' => $b->email ?? (string) $this->settings->get('centre_email', ''),
        ];
    }

    private function pdf(string $html): string
    {
        return Pdf::loadHTML($html)->setPaper('a4', 'portrait')->output();
    }

    private function invoice(int $id): array
    {
        $inv = Invoice::on('tenant')->with(['items', 'patient'])->find($id) ?? throw new EmailException('Invoice not found.');
        if (in_array($inv->status, ['draft', 'cancelled', 'void'], true)) throw new EmailException('Only finalized invoices can be emailed.');
        $rows = $inv->items->map(fn ($i) => '<tr><td style="padding:6px 8px;border-bottom:1px solid #eee;">' . e($i->description) . '</td>'
            . '<td style="padding:6px 8px;border-bottom:1px solid #eee;text-align:center;">' . e((string) $i->quantity) . '</td>'
            . '<td style="padding:6px 8px;border-bottom:1px solid #eee;text-align:right;">' . e($this->money((int) $i->unit_price)) . '</td>'
            . '<td style="padding:6px 8px;border-bottom:1px solid #eee;text-align:right;">' . e($this->money((int) $i->line_total)) . '</td></tr>')->implode('');
        $tot = fn ($label, $cents, $bold = false) => '<tr><td colspan="3" style="padding:4px 8px;text-align:right;' . ($bold ? 'font-weight:bold;' : '') . '">' . $label . '</td><td style="padding:4px 8px;text-align:right;' . ($bold ? 'font-weight:bold;' : '') . '">' . e($this->money((int) $cents)) . '</td></tr>';
        $content = '<table style="width:100%;border-collapse:collapse;font-size:11px;"><thead><tr style="background:#f1f5f9;">'
            . '<th style="padding:6px 8px;text-align:left;">Description</th><th style="padding:6px 8px;">Qty</th><th style="padding:6px 8px;text-align:right;">Price</th><th style="padding:6px 8px;text-align:right;">Amount</th></tr></thead><tbody>'
            . $rows . '</tbody><tfoot>'
            . $tot('Subtotal', $inv->subtotal) . ((int) $inv->discount ? $tot('Discount', -$inv->discount) : '') . ((int) $inv->tax_total ? $tot('Tax', $inv->tax_total) : '')
            . $tot('Total', $inv->total, true) . ((int) $inv->insurance_portion ? $tot('Insurance portion', $inv->insurance_portion) : '')
            . $tot('Paid', $inv->amount_paid) . $tot('Balance due', $inv->amount_due, true) . '</tfoot></table>';

        $svc = app(DocumentTemplateService::class);
        $tpl = $svc->resolveOrBuiltIn('invoice', $inv->branch_id);
        $html = $svc->renderBody($tpl, $this->centreTokens($inv->branch_id) + [
            'patient_name' => $inv->patient?->full_name, 'patient_number' => $inv->patient?->patient_number,
            'document_number' => $inv->invoice_number, 'date' => ($inv->finalized_at ?? $inv->created_at)?->format('d M Y'),
        ], ['content' => $content]);
        return ['patient' => $inv->patient, 'encounter_id' => $inv->encounter_id, 'filename' => "Invoice-{$inv->invoice_number}.pdf",
            'pdf' => $this->pdf($html), 'title' => "Invoice {$inv->invoice_number}"];
    }

    private function prescription(int $id): array
    {
        $rx = Prescription::on('tenant')->with('patient')->find($id) ?? throw new EmailException('Prescription not found.');
        if ($rx->status !== 'issued') throw new EmailException('Only issued prescriptions can be emailed.');
        $path = $rx->pdf_path ? realpath($rx->pdf_path) : false;
        $root = realpath($this->tenants->storagePath('prescriptions'));
        if (!$path || !$root || !str_starts_with($path, $root . DIRECTORY_SEPARATOR) || !is_file($path)) {
            throw new EmailException('The prescription PDF is not on file, so it can\'t be emailed. Download it from the prescription to check.');
        }
        return ['patient' => $rx->patient, 'encounter_id' => $rx->encounter_id, 'filename' => "Prescription-{$rx->prescription_number}.pdf",
            'pdf' => file_get_contents($path), 'title' => "Prescription {$rx->prescription_number}"];
    }

    private function labReport(int $orderId): array
    {
        $order = DB::connection('tenant')->table('lab_orders as lo')
            ->join('patients as p', 'p.id', '=', 'lo.patient_id')
            ->leftJoin('users as u', 'u.id', '=', 'lo.ordered_by')
            ->leftJoin('branches as b', 'b.id', '=', 'lo.branch_id')
            ->where('lo.id', $orderId)
            ->select('lo.id as order_id', 'lo.order_number', 'lo.created_at as ordered_at', 'lo.encounter_id', 'lo.branch_id', 'p.id as patient_id',
                'p.first_name', 'p.last_name', 'p.date_of_birth', 'p.gender', 'p.patient_number', 'u.name as doctor_name',
                'b.name as branch_name', 'b.phone as branch_phone', 'b.address as branch_address')
            ->first() ?? throw new EmailException('Lab order not found.');
        $results = DB::connection('tenant')->table('lab_results as lr')
            ->leftJoin('lab_order_items as li', 'li.id', '=', 'lr.lab_order_item_id')
            ->where('lr.lab_order_id', $orderId)
            ->select(DB::raw('COALESCE(lr.test_name, li.test_name) as test_name'), 'lr.value', 'lr.value_unit as unit', 'lr.reference_range', 'lr.flag', 'lr.interpretation_notes as notes')
            ->get();
        if ($results->isEmpty()) throw new EmailException('There are no results on this order yet.');
        $order->branch_phone = \App\Support\PhoneNumber::display($order->branch_phone);
        $html = view('pdf.lab-report', ['order' => $order, 'results' => $results, 'printedAt' => now()->format('d M Y H:i')])->render();
        return ['patient' => Patient::on('tenant')->find($order->patient_id), 'encounter_id' => $order->encounter_id,
            'filename' => "Lab-results-{$order->order_number}.pdf", 'pdf' => $this->pdf($html), 'title' => "Lab results {$order->order_number}"];
    }

    private function imagingReport(int $id): array
    {
        $r = ImagingReport::on('tenant')->find($id) ?? throw new EmailException('Imaging report not found.');
        $row = DB::connection('tenant')->table('imaging_reports as ir')
            ->join('imaging_orders as io', 'io.id', '=', 'ir.imaging_order_id')
            ->join('patients as p', 'p.id', '=', 'ir.patient_id')
            ->leftJoin('branches as b', 'b.id', '=', 'io.branch_id')
            ->where('ir.id', $id)
            ->select('ir.findings', 'ir.impression', 'ir.recommendations', 'ir.radiologist_name', 'ir.created_at as reported_at', 'io.order_number',
                'io.encounter_id', 'io.modality', 'io.body_part', 'io.clinical_indication as description', 'p.first_name', 'p.last_name',
                'p.date_of_birth', 'p.gender', 'p.patient_number', 'b.name as branch_name', 'b.address as branch_address', 'b.phone as branch_phone')
            ->first();
        // A report the imaging centre sent as a PDF is attached as it came; otherwise TTMed renders one.
        $file = $r->report_pdf_path ? \App\Documents\PatientFiles::absolute($r->report_pdf_path) : null;
        if ($file && strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'pdf') {
            $pdf = file_get_contents($file);
        } elseif ($row && ($row->findings || $row->impression)) {
            $row->branch_phone = \App\Support\PhoneNumber::display($row->branch_phone);
            $pdf = $this->pdf(view('pdf.imaging-report', ['report' => $row, 'printedAt' => now()->format('d M Y H:i')])->render());
        } else {
            throw new EmailException('This imaging report has no findings or PDF yet.');
        }
        $num = $row->order_number ?? $r->id;
        return ['patient' => Patient::on('tenant')->find($r->patient_id), 'encounter_id' => $row->encounter_id ?? null,
            'filename' => "Imaging-report-{$num}.pdf", 'pdf' => $pdf, 'title' => "Imaging report {$num}"];
    }

    private function instructions(int $encounterId): array
    {
        $ins = EncounterInstruction::on('tenant')->with(['patient', 'encounter'])->where('encounter_id', $encounterId)->first()
            ?? throw new EmailException('There are no care instructions for this visit.');
        $html = view('print.encounter-instructions', ['instruction' => $ins, 'forPdf' => true])->render();
        return ['patient' => $ins->patient, 'encounter_id' => $encounterId, 'filename' => 'Care-instructions-' . ($ins->created_at?->format('Y-m-d') ?? 'visit') . '.pdf',
            'pdf' => $this->pdf($html), 'title' => 'Your care instructions'];
    }
}
