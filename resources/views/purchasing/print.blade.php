<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ $po->po_number }}</title>
<style>
  @page { size: {{ $page['size'] }}; margin: {{ $page['margin'] }}; }
  * { box-sizing: border-box; }
  body { margin: 0; background: #f1f5f9; font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 11px; color: #1a1a2e; }
  .toolbar { max-width: 900px; margin: 0 auto; padding: 12px 0; display: flex; gap: 8px; justify-content: flex-end; font-family: -apple-system, "Segoe UI", Roboto, Arial, sans-serif; }
  .toolbar button { font: inherit; font-size: 13px; padding: 8px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; }
  .toolbar button.primary { background: #1d4ed8; color: #fff; border-color: #1d4ed8; }
  .sheet { max-width: 900px; margin: 0 auto 24px; background: #fff; box-shadow: 0 2px 16px rgba(0,0,0,.08); }
  @media print {
    body { background: #fff; }
    .toolbar { display: none; }
    .sheet { max-width: none; margin: 0; box-shadow: none; }
    .sheet .doc-page { padding: 0 !important; }
  }
  {!! $css !!}
</style>
</head>
<body>
<div class="toolbar"><button type="button" onclick="window.close()">Close</button><button type="button" class="primary" onclick="window.print()">Print / Save as PDF</button></div>
<div class="sheet">{!! $watermark !!}{!! $body !!}</div>
</body>
</html>
