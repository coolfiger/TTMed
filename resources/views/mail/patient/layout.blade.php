{{-- Email to a patient, in the medical centre's name. Table layout for Outlook, Gmail and phones. --}}
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>@yield('title')</title></head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;padding:24px 12px;">
<tr><td align="center">
  <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:10px;border:1px solid #e2e8f0;">
    <tr><td style="padding:22px 28px 14px;border-bottom:1px solid #f1f5f9;">
      @if($logoUrl)<img src="{{ $logoUrl }}" alt="{{ $centre }}" style="display:block;border:0;max-height:56px;max-width:240px;height:auto;width:auto;margin-bottom:6px;">@endif
      <div style="font-size:18px;font-weight:bold;color:#1e3a8a;">{{ $centre }}</div>
      @if($centreAddress || $centrePhone)<div style="font-size:12px;color:#64748b;margin-top:2px;">{{ $centreAddress }}@if($centreAddress && $centrePhone) · @endif{{ $centrePhone }}</div>@endif
    </td></tr>
    <tr><td style="padding:20px 28px 26px;font-size:15px;line-height:1.55;">@yield('body')</td></tr>
  </table>
  <p style="font-size:11px;color:#64748b;margin:14px 0 0;max-width:560px;line-height:1.5;">This email contains private health information for the person named above. If it reached you by mistake, please delete it and let {{ $centre }} know{{ $centreEmail ? ' at ' . $centreEmail : '' }}.<br>Sent by {{ $centre }} using TTMed.</p>
</td></tr></table>
</body></html>
