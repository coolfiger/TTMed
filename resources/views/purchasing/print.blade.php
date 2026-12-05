@php $money = fn ($c) => number_format($c / 100, 2); @endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ $po->po_number }} — {{ $centre['name'] }}</title>
<style>
  @page { size: A4 portrait; margin: 14mm 12mm; }
  * { box-sizing: border-box; }
  body { font-family: -apple-system, "Segoe UI", Roboto, Arial, sans-serif; color: #0f172a; font-size: 12px; margin: 0; background: #f1f5f9; }
  .page { max-width: 900px; margin: 0 auto; background: #fff; padding: 32px 36px; }
  .toolbar { max-width: 900px; margin: 0 auto; padding: 12px 0; display: flex; gap: 8px; justify-content: flex-end; }
  .toolbar button { font: inherit; font-size: 13px; padding: 8px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; }
  .toolbar button.primary { background: #1d4ed8; color: #fff; border-color: #1d4ed8; }
  header { display: flex; justify-content: space-between; gap: 24px; border-bottom: 2px solid #1d4ed8; padding-bottom: 12px; margin-bottom: 16px; }
  .centre { font-size: 16px; font-weight: 700; color: #1d4ed8; }
  .muted { color: #475569; line-height: 1.5; }
  h1 { font-size: 22px; margin: 0; text-align: right; letter-spacing: .02em; }
  .meta { text-align: right; line-height: 1.6; }
  .parties { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px; }
  .box { border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px 12px; line-height: 1.5; }
  .box b.h { display: block; font-size: 10px; text-transform: uppercase; letter-spacing: .05em; color: #64748b; margin-bottom: 3px; }
  table { width: 100%; border-collapse: collapse; }
  th { text-align: left; background: #f1f5f9; border-bottom: 1px solid #cbd5e1; padding: 7px 8px; font-size: 10.5px; text-transform: uppercase; letter-spacing: .03em; }
  td { padding: 6px 8px; border-bottom: 1px solid #f1f5f9; vertical-align: top; }
  .num { text-align: right; white-space: nowrap; }
  .totals { margin-left: auto; width: 280px; margin-top: 10px; }
  .totals td { border: 0; padding: 3px 8px; }
  .totals tr.grand td { font-weight: 700; font-size: 14px; border-top: 2px solid #0f172a; }
  .notes { margin-top: 18px; border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px 12px; }
  .sign { margin-top: 36px; display: grid; grid-template-columns: 1fr 1fr; gap: 40px; }
  .sign div { border-top: 1px solid #94a3b8; padding-top: 4px; color: #475569; font-size: 11px; }
  footer { margin-top: 20px; color: #94a3b8; font-size: 10px; }
  @media print { body { background: #fff; } .toolbar { display: none; } .page { padding: 0; max-width: none; } }
</style>
</head>
<body>
<div class="toolbar"><button type="button" onclick="window.close()">Close</button><button type="button" class="primary" onclick="window.print()">Print / Save as PDF</button></div>
<div class="page">
  <header>
    <div>
      <div class="centre">{{ $centre['name'] }}</div>
      <div class="muted">{{ $centre['address'] }}@if($centre['phone'])<br>Tel {{ $centre['phone'] }}@endif @if($centre['email']) · {{ $centre['email'] }}@endif</div>
    </div>
    <div>
      <h1>PURCHASE ORDER</h1>
      <div class="meta"><b>{{ $po->po_number }}</b><br>Date: {{ $po->order_date->format('d M Y') }}
        @if($po->expected_date)<br>Required by: {{ $po->expected_date->format('d M Y') }}@endif
        @if($po->supplier_reference)<br>Your ref: {{ $po->supplier_reference }}@endif</div>
    </div>
  </header>

  <div class="parties">
    <div class="box"><b class="h">Supplier</b>
      <b>{{ $po->supplier->name }}</b><br>
      @if($po->supplier->contact_name)Attn: {{ $po->supplier->contact_name }}<br>@endif
      {{ $po->supplier->address }}{{ $po->supplier->city ? ', ' . $po->supplier->city : '' }}<br>
      @php $supEmail = $po->supplier->order_email ?: $po->supplier->email; @endphp
      {{ $po->supplier->phone }}{{ $supEmail ? ' · ' . $supEmail : '' }}
      @if($po->supplier->account_number)<br>Our account no.: {{ $po->supplier->account_number }}@endif
    </div>
    <div class="box"><b class="h">Deliver to</b>
      <b>{{ $po->location->branch?->name }}</b><br>{{ $po->location->name }}<br>
      Payment terms: {{ $po->supplier->payment_terms_days ? 'Net ' . $po->supplier->payment_terms_days . ' days' : 'Cash on delivery' }}
    </div>
  </div>

  <table>
    <thead><tr><th>#</th><th>Item</th><th class="num">Quantity</th><th class="num">Unit price</th><th class="num">VAT</th><th class="num">Amount</th></tr></thead>
    <tbody>
      @foreach($po->lines as $i => $l)
        @php $packs = $l->order_unit === 'pack'; $q = $packs ? intdiv($l->quantity, max(1, $l->pack_size)) : $l->quantity; @endphp
        <tr>
          <td>{{ $i + 1 }}</td>
          <td>{{ $l->description }}<br><span class="muted" style="font-size:10.5px">Code {{ $l->item->code }}@if($packs) · {{ $l->item->pack_unit ?: 'pack' }} of {{ $l->pack_size }} {{ $l->item->unit }}@endif</span></td>
          <td class="num">{{ number_format($q) }} {{ $packs ? ($l->item->pack_unit ?: 'pack') : $l->item->unit }}</td>
          <td class="num">{{ $money($q ? round($l->line_total / $q) : 0) }}</td>
          <td class="num">{{ rtrim(rtrim(number_format($l->vat_rate, 2), '0'), '.') }}%</td>
          <td class="num">{{ $money($l->line_total) }}</td>
        </tr>
      @endforeach
    </tbody>
  </table>
  <table class="totals">
    <tr><td>Subtotal</td><td class="num">{{ $money($po->subtotal) }}</td></tr>
    <tr><td>VAT</td><td class="num">{{ $money($po->vat_total) }}</td></tr>
    @if($po->shipping)<tr><td>Delivery</td><td class="num">{{ $money($po->shipping) }}</td></tr>@endif
    <tr class="grand"><td>Total (TTD)</td><td class="num">{{ $money($po->total) }}</td></tr>
  </table>

  @if($po->notes)<div class="notes"><b>Notes:</b> {{ $po->notes }}</div>@endif
  <div class="notes muted">Please quote <b>{{ $po->po_number }}</b> on your invoice and delivery note. Medicines and vaccines must show batch number and expiry date and should have at least 12 months shelf life on delivery unless agreed.</div>

  <div class="sign">
    <div>Raised by: {{ $po->creator?->name }}</div>
    <div>Authorised by: {{ $po->approver?->name ?? ($po->approved_at ? 'Within approval limit' : '') }}{{ $po->approved_at ? ' · ' . $po->approved_at->format('d M Y') : '' }}</div>
  </div>
  <footer>Printed {{ now()->format('d M Y H:i') }}</footer>
</div>
</body>
</html>
