@php $p = $order->patient; $small = $h < 30; @endphp
<!DOCTYPE html>
<html><head><meta charset="utf-8"><style>
    @page { margin: 0; }
    body { margin: 0; font-family: DejaVu Sans, sans-serif; color: #000; }
    .label { width: {{ $w - 4.5 }}mm; height: {{ $h - 2.6 }}mm; padding: 1.2mm 2mm 0 2mm; overflow: hidden; }
    .next { page-break-before: always; }
    .name { font-size: {{ $small ? 7 : 9 }}pt; font-weight: bold; white-space: nowrap; overflow: hidden; line-height: 1.1; }
    .meta { font-size: {{ $small ? 5.2 : 6.5 }}pt; line-height: 1.1; white-space: nowrap; overflow: hidden; }
</style></head><body>
@foreach($containers as $c)
    <div class="label{{ $loop->first ? '' : ' next' }}">
        <div class="name">{{ mb_strtoupper($p?->last_name) }}, {{ $p?->first_name }}</div>
        <div class="meta">{{ $p?->date_of_birth?->format('d/m/Y') }} {{ $p?->gender }} · {{ $p?->patient_number }}</div>
        <div class="meta"><strong>{{ $c['container'] }}</strong> · {{ implode(' ', array_slice($c['codes'], 0, 6)) }}{{ count($c['codes']) > 6 ? '…' : '' }}</div>
        <div style="margin-top:0.4mm;line-height:0;">{!! $barcode !!}</div>
        <div class="meta">{{ $order->order_number }} · {{ ($order->collected_at ?? now())->format('d/m/y H:i') }}</div>
    </div>
@endforeach
</body></html>
