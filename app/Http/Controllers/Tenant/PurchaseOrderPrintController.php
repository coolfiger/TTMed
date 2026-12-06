<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\PurchaseOrder;
use App\Services\AuditService;
use App\Services\CentreSettingsService;
use App\Tenancy\TenantContext;

class PurchaseOrderPrintController extends Controller
{
    public function __invoke(int $id, CentreSettingsService $settings, TenantContext $tenant, AuditService $audit)
    {
        $po = PurchaseOrder::on('tenant')->with(['supplier', 'location.branch', 'lines.item', 'approver:id,name', 'creator:id,name'])->findOrFail($id);
        abort_if(in_array($po->status, ['draft', 'cancelled'], true), 404);
        $audit->logTenant('purchasing.printed', 'purchase_order', $po->id, null, ['po_number' => $po->po_number]);
        return response()->view('purchasing.print', [
            'po' => $po,
            'footer' => app(\App\Inventory\InventorySettings::class)->get('purchasing.po_footer'),
            'centre' => [
                'name' => $settings->get('centre_name') ?: ($tenant->get()?->name ?? 'Medical Centre'),
                'address' => $settings->get('centre_address'), 'phone' => $settings->get('centre_phone'), 'email' => $settings->get('centre_email'),
            ],
        ])->header('Cache-Control', 'no-store');
    }
}
