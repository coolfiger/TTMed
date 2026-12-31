<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Labs\LabPrint;
use App\Labs\LabResults;
use App\Labs\LabWorkflow;
use App\Models\Tenant\LabOrder;
use App\Services\AuditService;
use App\Services\CentreSettingsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;

/** The lab request form (A4) and specimen labels for an order, as PDFs. */
class LabPrintController extends Controller
{
    private function order(int $id): LabOrder
    {
        $u = Auth::guard('tenant')->user();
        abort_unless($u && (LabWorkflow::canOrder($u) || LabWorkflow::canCollect($u) || LabResults::canEnter($u)), 403);
        return LabOrder::on('tenant')->with(['items.test', 'items.panel.tests', 'patient', 'orderedBy:id,name', 'partner', 'branch'])->findOrFail($id);
    }

    public function form(int $id, AuditService $audit)
    {
        $order = $this->order($id);
        $audit->logTenant('lab.request_form_printed', 'Patient', $order->patient_id, null, ['order' => $order->order_number]);
        $pdf = Pdf::loadView('pdf.lab-request', ['order' => $order, 'barcode' => LabPrint::barcode($order->order_number, 12)])->setPaper('a4');
        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Lab-request-' . $order->order_number . '.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    public function labels(int $id, AuditService $audit, CentreSettingsService $settings)
    {
        $order = $this->order($id);
        [$label, $w, $h] = LabPrint::LABEL_SIZES[(string) $settings->get('lab.label_size', '50x25')] ?? LabPrint::LABEL_SIZES['50x25'];
        $audit->logTenant('lab.labels_printed', 'Patient', $order->patient_id, null, ['order' => $order->order_number]);
        $mm = fn ($v) => $v * 72 / 25.4;
        $pdf = Pdf::loadView('pdf.lab-labels', ['order' => $order, 'containers' => LabPrint::containers($order), 'w' => $w, 'h' => $h,
            'barcode' => LabPrint::barcode($order->order_number, max(4.5, $h * 0.22), min(0.3, ($w - 4) / 190))])->setPaper([0, 0, $mm($w), $mm($h)]);
        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Lab-labels-' . $order->order_number . '.pdf"', 'Cache-Control' => 'private, no-store']);
    }
}
