<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ $report->title() }} — {{ $runner->centreName() }}</title>
<style>
  @page { size: A4 {{ count($result['columns']) > 7 ? 'landscape' : 'portrait' }}; margin: 14mm 12mm; }
  * { box-sizing: border-box; }
  body { font-family: -apple-system, "Segoe UI", Roboto, Arial, sans-serif; color: #0f172a; font-size: 11.5px; margin: 0; background: #f1f5f9; }
  .page { max-width: 1100px; margin: 0 auto; background: #fff; padding: 28px 32px; }
  .toolbar { max-width: 1100px; margin: 0 auto; padding: 12px 0; display: flex; gap: 8px; justify-content: flex-end; }
  .toolbar button { font: inherit; font-size: 13px; padding: 8px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; }
  .toolbar button.primary { background: #1d4ed8; color: #fff; border-color: #1d4ed8; }
  header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #1d4ed8; padding-bottom: 10px; margin-bottom: 14px; gap: 20px; }
  h1 { font-size: 19px; margin: 0 0 2px; }
  .centre { font-weight: 700; color: #1d4ed8; font-size: 13px; }
  .meta { text-align: right; color: #475569; line-height: 1.5; }
  .desc { color: #475569; margin: 0 0 12px; }
  .cards { display: grid; grid-template-columns: repeat({{ max(1, min(5, count($result['cards']))) }}, 1fr); gap: 8px; margin-bottom: 14px; }
  .card { border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px 10px; }
  .card b { display: block; font-size: 15px; margin-top: 2px; }
  .card span { color: #64748b; font-size: 10.5px; }
  .card.warn b { color: #b45309; } .card.alert b { color: #b91c1c; }
  table { width: 100%; border-collapse: collapse; }
  th { text-align: left; background: #f1f5f9; border-bottom: 1px solid #cbd5e1; padding: 6px 7px; font-size: 10.5px; text-transform: uppercase; letter-spacing: .03em; color: #334155; }
  td { padding: 5px 7px; border-bottom: 1px solid #f1f5f9; vertical-align: top; }
  td.num, th.num { text-align: right; white-space: nowrap; }
  tr { page-break-inside: avoid; }
  tfoot td { font-weight: 700; border-top: 2px solid #cbd5e1; }
  .notes { margin-top: 12px; color: #475569; font-size: 10.5px; }
  .confidential { margin-top: 14px; padding: 8px 10px; border: 1px solid #fecaca; background: #fef2f2; color: #991b1b; font-size: 10.5px; border-radius: 6px; }
  footer { margin-top: 16px; color: #94a3b8; font-size: 10px; display: flex; justify-content: space-between; }
  @media print { body { background: #fff; } .toolbar { display: none; } .page { padding: 0; max-width: none; } }
</style>
</head>
<body>
<div class="toolbar">
  <button type="button" onclick="window.close()">Close</button>
  <button type="button" class="primary" onclick="window.print()">Print / Save as PDF</button>
</div>
<div class="page">
  <header>
    <div>
      {!! app(\App\Branding\Branding::class)->documentImg(44, 180) !!}
      <div class="centre">{{ $runner->centreName() }}</div>
      <h1>{{ $report->title() }}</h1>
    </div>
    <div class="meta">
      @if($report->usesDateRange())<div><strong>Period:</strong> {{ $filters->from->format('d M Y') }} – {{ $filters->to->format('d M Y') }}</div>@else<div><strong>As of:</strong> {{ now()->format('d M Y') }}</div>@endif
      @if($report->usesBranch())<div><strong>Branch:</strong> {{ $filters->branchName ?? 'All branches' }}</div>@endif
      @if($doctor)<div><strong>Doctor:</strong> Dr. {{ $doctor->first_name }} {{ $doctor->last_name }}</div>@endif
      <div><strong>Generated:</strong> {{ now()->format('d M Y H:i') }} by {{ $user->name }}</div>
    </div>
  </header>
  <p class="desc">{{ $report->description() }}</p>

  @if($result['cards'])
    <div class="cards">
      @foreach($result['cards'] as $c)
        <div class="card {{ $c['level'] ?? '' }}"><span>{{ $c['label'] }}</span><b>{{ $runner->format($c['value'], $c['type'] ?? 'int') }}</b>@if(!empty($c['hint']))<span>{{ $c['hint'] }}</span>@endif</div>
      @endforeach
    </div>
  @endif

  @if(count($result['rows']))
    <table>
      <thead><tr>
        @foreach($result['columns'] as $col)
          <th class="{{ in_array($col['type'] ?? 'text', ['int', 'money', 'decimal', 'percent', 'minutes']) ? 'num' : '' }}">{{ $col['label'] }}</th>
        @endforeach
      </tr></thead>
      <tbody>
        @foreach($result['rows'] as $row)
          <tr>
            @foreach($result['columns'] as $k => $col)
              <td class="{{ in_array($col['type'] ?? 'text', ['int', 'money', 'decimal', 'percent', 'minutes']) ? 'num' : '' }}">{{ $runner->format($row[$k] ?? null, $col['type'] ?? 'text') }}</td>
            @endforeach
          </tr>
        @endforeach
      </tbody>
      @if($totals = $runner->totals($result))
        <tfoot><tr>
          @foreach($result['columns'] as $k => $col)
            <td class="{{ array_key_exists($k, $totals) ? 'num' : '' }}">{{ $loop->first && !array_key_exists($k, $totals) ? 'Total' : (array_key_exists($k, $totals) ? $runner->format($totals[$k], $col['type']) : '') }}</td>
          @endforeach
        </tr></tfoot>
      @endif
    </table>
  @else
    <p>No data for the selected filters.</p>
  @endif

  @if($result['notes'])<div class="notes">@foreach($result['notes'] as $n)<div>{{ $n }}</div>@endforeach</div>@endif
  @if($report->identifiesPatients())
    <div class="confidential">CONFIDENTIAL — contains patient information. Store securely and destroy when no longer needed.</div>
  @endif
  <footer><span>{{ $runner->centreName() }} · TTMed</span><span>Amounts in {{ $runner->currency() }}</span></footer>
</div>
</body>
</html>
