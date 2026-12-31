@php $date = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d/m/Y') : ''; $money = fn ($c) => number_format(((int) $c) / 100, 2); @endphp
<!DOCTYPE html>
<html><head><meta charset="utf-8"><style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; margin: 0; }
    .page { padding: 28px 34px; }
    h1 { font-size: 15px; margin: 0; color: #1e3a8a; }
    h2 { font-size: 10px; text-transform: uppercase; letter-spacing: .5px; color: #1e3a8a; margin: 14px 0 4px; }
    table { width: 100%; border-collapse: collapse; }
    .box td { border: 1px solid #cbd5e1; padding: 5px 7px; vertical-align: top; }
    .lbl { font-size: 8px; text-transform: uppercase; color: #64748b; }
    .lines th { background: #f1f5f9; text-align: left; padding: 5px 7px; font-size: 9px; border-bottom: 1px solid #cbd5e1; }
    .lines td { padding: 5px 7px; border-bottom: 1px solid #e2e8f0; }
    .r { text-align: right; }
</style></head><body><div class="page">
    <table><tr>
        <td>{!! app(\App\Branding\Branding::class)->documentImg(44, 190) !!}<div style="font-weight:bold;font-size:12px;color:#1e3a8a;">{{ $d['centre.name'] }}</div>
            <div style="color:#555;">{{ $d['centre.address'] }}@if($d['centre.phone']) · {{ $d['centre.phone'] }}@endif</div></td>
        <td style="text-align:right;"><h1>INSURANCE CLAIM SUMMARY</h1><div>To accompany the insurer's claim form</div><div style="margin-top:3px;">Invoice {{ $d['invoice.number'] }} · {{ $date($d['invoice.date']) }}</div></td>
    </tr></table>
    <div style="border-bottom:2px solid #1e3a8a;margin:10px 0 4px;"></div>

    <h2>Patient and insurance</h2>
    <table class="box">
        <tr><td style="width:34%;"><div class="lbl">Patient</div><strong>{{ $d['patient.full_name'] }}</strong></td><td><div class="lbl">Date of birth</div>{{ $date($d['patient.dob']) }}</td>
            <td><div class="lbl">Sex</div>{{ $d['patient.sex_word'] }}</td><td><div class="lbl">ID number</div>{{ $d['patient.national_id'] }}</td></tr>
        <tr><td colspan="2"><div class="lbl">Address</div>{{ $d['patient.address'] }}</td><td colspan="2"><div class="lbl">Phone</div>{{ $d['patient.phone'] }}</td></tr>
        <tr><td><div class="lbl">Insurer</div>{{ $d['policy.insurer'] }}</td><td><div class="lbl">Policy / member no.</div>{{ $d['policy.number'] }}</td>
            <td><div class="lbl">Group / certificate no.</div>{{ $d['policy.group_number'] }}</td><td><div class="lbl">Employer</div>{{ $d['patient.employer'] }}</td></tr>
    </table>

    <h2>Visit</h2>
    <table class="box">
        <tr><td style="width:34%;"><div class="lbl">Date of visit</div>{{ $date($d['visit.date']) }}</td><td colspan="3"><div class="lbl">Presenting complaint</div>{{ $d['visit.complaint'] }}</td></tr>
        <tr><td colspan="4"><div class="lbl">Diagnosis (ICD-10)</div>@forelse($d['diagnoses.code_text'] as $x){{ $x }}<br>@empty — @endforelse</td></tr>
        <tr><td colspan="2"><div class="lbl">Doctor</div>{{ $d['doctor.name'] }}</td><td colspan="2"><div class="lbl">Medical Board registration</div>{{ $d['doctor.registration'] }}</td></tr>
    </table>

    <h2>Services and charges</h2>
    <table class="lines">
        <thead><tr><th>Date</th><th>Service</th><th class="r">Qty</th><th class="r">Amount (TT$)</th></tr></thead>
        <tbody>
        @foreach($invoice->items as $i)
            <tr><td>{{ $date($d['invoice.date']) }}</td><td>{{ $i->description }}</td><td class="r">{{ $i->quantity }}</td><td class="r">{{ $money($i->line_total) }}</td></tr>
        @endforeach
        <tr><td colspan="3" class="r"><strong>Total charged</strong></td><td class="r"><strong>{{ $money($d['invoice.total']) }}</strong></td></tr>
        <tr><td colspan="3" class="r">Paid by the patient</td><td class="r">{{ $money($d['invoice.paid']) }}</td></tr>
        </tbody>
    </table>

    <table style="margin-top:34px;"><tr>
        <td style="width:45%;padding-right:20px;"><div style="border-bottom:1px solid #333;height:16px;"></div><div class="lbl">Doctor's signature and stamp</div></td>
        <td style="width:25%;"><div style="border-bottom:1px solid #333;height:16px;">{{ $date($d['today']) }}</div><div class="lbl">Date</div></td><td></td>
    </tr></table>
</div></body></html>
