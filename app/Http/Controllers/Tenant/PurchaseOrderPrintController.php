<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Inventory\InventorySettings;
use App\Models\Tenant\PurchaseOrder;
use App\Services\AuditService;
use App\Services\CentreSettingsService;
use App\Services\DocumentTemplateService;
use App\Tenancy\TenantContext;

/**
 * Prints a purchase order through the centre's "Purchase Order" document
 * template (Settings → Document Templates), falling back to the built-in layout.
 */
class PurchaseOrderPrintController extends Controller
{
    public function __invoke(int $id, CentreSettingsService $settings, TenantContext $tenant, AuditService $audit, DocumentTemplateService $templates)
    {
        $po = PurchaseOrder::on('tenant')->with(['supplier', 'location.branch', 'lines.item', 'approver:id,name', 'creator:id,name'])->findOrFail($id);
        abort_if(in_array($po->status, ['draft', 'cancelled'], true), 404);

        $template = $templates->resolveOrBuiltIn('purchase_order', $po->location?->branch_id);
        $body = $templates->fillTokens($template, $this->tokens($po, $settings, $tenant), $this->htmlTokens($po));

        $audit->logTenant('purchasing.printed', 'purchase_order', $po->id, null, ['po_number' => $po->po_number, 'template' => $template->id ? $template->name : 'built-in']);

        return response()->view('purchasing.print', [
            'po' => $po,
            'body' => $body,
            'css' => $templates->buildCss($template) . "\n" . $templates->buildWatermarkCss($template),
            'watermark' => $templates->watermarkHtml($template),
            'page' => [
                'size' => ($template->page_size ?: 'A4') . ' ' . ($template->orientation ?: 'portrait'),
                'margin' => implode(' ', $templates->margins($template)),
            ],
        ])->header('Cache-Control', 'no-store');
    }

    private function tokens(PurchaseOrder $po, CentreSettingsService $settings, TenantContext $tenant): array
    {
        $branch = $po->location?->branch;
        $approved = $po->approver?->name ?? ($po->approved_at ? 'Within approval limit' : '');

        return [
            'branch_name' => $settings->get('centre_name') ?: ($tenant->get()?->name ?? 'Medical Centre'),
            'branch_address' => $branch?->address ?: $settings->get('centre_address'),
            'branch_phone' => $branch?->phone ?: $settings->get('centre_phone'),
            'branch_email' => $branch?->email ?: $settings->get('centre_email'),
            'document_number' => $po->po_number,
            'date' => $po->order_date?->format('d M Y'),
            'required_by' => $po->expected_date?->format('d M Y') ?? '—',
            'supplier_reference' => $po->supplier_reference ?: '—',
            'supplier_name' => $po->supplier->name,
            'supplier_number' => $po->supplier->supplier_number,
            'payment_terms' => $po->supplier->payment_terms_days ? 'Net ' . $po->supplier->payment_terms_days . ' days' : 'Cash on delivery',
            'total' => 'TTD ' . $this->money($po->total),
            'notes' => $po->notes ? 'Notes: ' . $po->notes : '',
            'po_footer' => app(InventorySettings::class)->get('purchasing.po_footer'),
            'raised_by' => $po->creator?->name,
            'authorised_by' => $approved . ($po->approved_at ? ' · ' . $po->approved_at->format('d M Y') : ''),
            'printed_at' => now()->format('d M Y H:i'),
        ];
    }

    /** HTML blocks built here; every value inside is escaped. */
    private function htmlTokens(PurchaseOrder $po): array
    {
        $s = $po->supplier;
        $supEmail = $s->order_email ?: $s->email;
        $supplier = '<strong>' . e($s->name) . '</strong>'
            . ($s->contact_name ? '<br>Attn: ' . e($s->contact_name) : '')
            . (($s->address || $s->city) ? '<br>' . e(trim($s->address . ($s->city ? ', ' . $s->city : ''), ', ')) : '')
            . (($s->phone || $supEmail) ? '<br>' . e(implode(' · ', array_filter([$s->phone, $supEmail]))) : '')
            . ($s->account_number ? '<br>Our account no.: ' . e($s->account_number) : '')
            . '<br>Supplier no.: ' . e($s->supplier_number);

        $deliver = '<strong>' . e($po->location?->branch?->name) . '</strong><br>' . e($po->location?->name);

        return ['supplier_details' => $supplier, 'deliver_to' => $deliver, 'content' => $this->linesTable($po)];
    }

    private function linesTable(PurchaseOrder $po): string
    {
        $th = 'text-align:left;background:#f1f5f9;border-bottom:1px solid #cbd5e1;padding:7px 8px;font-size:9.5px;text-transform:uppercase;letter-spacing:.03em;';
        $td = 'padding:6px 8px;border-bottom:1px solid #eef2f6;vertical-align:top;';
        $num = 'text-align:right;white-space:nowrap;';

        $rows = '';
        foreach ($po->lines as $i => $l) {
            $packs = $l->order_unit === 'pack';
            $packUnit = $l->item->pack_unit ?: 'pack';
            $q = $packs ? intdiv($l->quantity, max(1, $l->pack_size)) : $l->quantity;
            $unit = $packs ? $packUnit : ($l->unit_label ?? $l->item->unit);
            $sub = 'Code ' . e($l->item->code) . ($packs ? ' · ' . e($packUnit) . ' of ' . (int) $l->pack_size . ' ' . e($l->item->unit) : '');
            $vat = rtrim(rtrim(number_format((float) $l->vat_rate, 2), '0'), '.') . '%';

            $rows .= '<tr>'
                . '<td style="' . $td . '">' . ($i + 1) . '</td>'
                . '<td style="' . $td . '">' . e($l->description) . '<br><span style="color:#64748b;font-size:9.5px;">' . $sub . '</span></td>'
                . '<td style="' . $td . $num . '">' . number_format($q) . ' ' . e($unit) . '</td>'
                . '<td style="' . $td . $num . '">' . $this->money($q ? (int) round($l->line_total / $q) : 0) . '</td>'
                . '<td style="' . $td . $num . '">' . $vat . '</td>'
                . '<td style="' . $td . $num . '">' . $this->money($l->line_total) . '</td>'
                . '</tr>';
        }

        $total = fn ($label, $value, $grand = false) => '<tr><td style="padding:3px 8px;' . ($grand ? 'font-weight:700;font-size:13px;border-top:2px solid #1a1a2e;' : '') . '">' . $label . '</td>'
            . '<td style="padding:3px 8px;' . $num . ($grand ? 'font-weight:700;font-size:13px;border-top:2px solid #1a1a2e;' : '') . '">' . $value . '</td></tr>';

        return '<table style="width:100%;border-collapse:collapse;">'
            . '<thead><tr><th style="' . $th . '">#</th><th style="' . $th . '">Item</th><th style="' . $th . $num . '">Quantity</th>'
            . '<th style="' . $th . $num . '">Unit price</th><th style="' . $th . $num . '">VAT</th><th style="' . $th . $num . '">Amount</th></tr></thead>'
            . '<tbody>' . $rows . '</tbody></table>'
            . '<table style="margin-left:auto;width:280px;margin-top:10px;border-collapse:collapse;">'
            . $total('Subtotal', $this->money($po->subtotal))
            . $total('VAT', $this->money($po->vat_total))
            . ($po->shipping ? $total('Delivery', $this->money($po->shipping)) : '')
            . $total('Total (TTD)', $this->money($po->total), true)
            . '</table>';
    }

    private function money(?int $cents): string
    {
        return number_format(($cents ?? 0) / 100, 2);
    }
}
