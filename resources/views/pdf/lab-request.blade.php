@php
    $p = $order->patient;
    $centre = trim((string) app(\App\Services\CentreSettingsService::class)->get('centre_name', '')) ?: (app(\App\Tenancy\TenantContext::class)->get()?->name ?? '');
    $rows = app(\App\Labs\LabResults::class)->rows($order);
@endphp
<!DOCTYPE html>
<html><head><meta charset="utf-8"><style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; margin: 0; }
    .page { padding: 26px 32px; }
    h1 { font-size: 15px; margin: 0; color: #1e3a8a; letter-spacing: .5px; }
    table { width: 100%; border-collapse: collapse; }
    .box td { border: 1px solid #cbd5e1; padding: 5px 7px; vertical-align: top; }
    .lbl { font-size: 8px; text-transform: uppercase; color: #64748b; letter-spacing: .4px; }
    .tests th { background: #f1f5f9; text-align: left; padding: 5px 7px; font-size: 9px; border-bottom: 1px solid #cbd5e1; }
    .tests td { padding: 5px 7px; border-bottom: 1px solid #e2e8f0; }
    .sign td { padding-top: 22px; }
    .line { border-bottom: 1px solid #333; height: 14px; }
</style></head><body><div class="page">
    <table><tr>
        <td style="width:60%;">{!! app(\App\Branding\Branding::class)->documentImg(48, 200) !!}<div style="font-size:13px;font-weight:bold;color:#1e3a8a;">{{ $centre }}</div>
            <div style="color:#555;">{{ $order->branch?->name }}@if($order->branch?->phone) · {{ \App\Support\PhoneNumber::display($order->branch->phone) }}@endif</div></td>
        <td style="text-align:right;"><h1>LAB REQUEST</h1><div style="margin-top:4px;">{!! $barcode !!}</div><div style="font-weight:bold;">{{ $order->order_number }}</div></td>
    </tr></table>
    <div style="border-bottom:2px solid #1e3a8a;margin:10px 0 12px;"></div>

    <table class="box">
        <tr><td style="width:40%;"><div class="lbl">Patient</div><strong>{{ $p?->first_name }} {{ $p?->last_name }}</strong></td>
            <td><div class="lbl">Patient number</div>{{ $p?->patient_number }}</td>
            <td><div class="lbl">Date of birth</div>{{ $p?->date_of_birth?->format('d M Y') }}</td>
            <td><div class="lbl">Sex</div>{{ ['M' => 'Male', 'F' => 'Female', 'O' => 'Other'][$p?->gender] ?? '' }}</td></tr>
        <tr><td><div class="lbl">Requested by</div>{{ $order->orderedBy?->name }}</td>
            <td><div class="lbl">Date requested</div>{{ $order->ordered_at?->format('d M Y H:i') }}</td>
            <td><div class="lbl">Priority</div>{{ $order->order_type === 'stat' ? 'URGENT' : 'Routine' }}</td>
            <td><div class="lbl">Fasting</div>{{ $order->fasting ? 'Yes' : 'No' }}</td></tr>
        <tr><td colspan="2"><div class="lbl">Laboratory</div>{{ $order->partner?->name ?? ($order->hasExternal() ? '' : 'In-house') }}@if($order->partner?->account_number) · account {{ $order->partner->account_number }}@endif</td>
            <td colspan="2"><div class="lbl">Patient phone</div>{{ \App\Support\PhoneNumber::display($p?->phone_primary) }}</td></tr>
        @if($order->clinical_notes)<tr><td colspan="4"><div class="lbl">Clinical information</div>{{ $order->clinical_notes }}</td></tr>@endif
    </table>

    <table class="tests" style="margin-top:12px;">
        <thead><tr><th>Code</th><th>Test</th><th>Specimen</th><th>Container</th></tr></thead>
        <tbody>
        @foreach($rows as $r)
            <tr><td>{{ $r['test']?->code ?? $r['item']->test_code }}</td><td>{{ $r['test']?->name ?? $r['item']->test_name }}@if($r['item']->lab_panel_id)<span style="color:#64748b;"> ({{ $r['item']->test_name }})</span>@endif</td>
                <td>{{ $r['test']?->specimen_type }}</td><td>{{ $r['test']?->container }}</td></tr>
        @endforeach
        </tbody>
    </table>

    <table class="sign">
        <tr><td style="width:33%;padding-right:12px;"><div class="line"></div><div class="lbl">Requesting doctor's signature</div></td>
            <td style="width:33%;padding-right:12px;"><div class="line">{{ $order->collected_at?->format('d M Y H:i') }}</div><div class="lbl">Specimen collected (date and time)</div></td>
            <td><div class="line"></div><div class="lbl">Collected by</div></td></tr>
    </table>
    <p style="margin-top:18px;color:#64748b;font-size:8px;">Please quote {{ $order->order_number }} on the results so they can be matched to this request.</p>
</div></body></html>
