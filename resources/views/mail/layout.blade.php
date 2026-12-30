{{-- Plain, table-based email layout: works in Outlook, Gmail and phone mail apps. --}}
@php $logo = 'https://' . config('tenancy.platform_subdomain', 'platform') . '.' . config('tenancy.domain', 'ttmed.app') . '/images/brand/ttmed-logo-email.png'; @endphp
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>@yield('title')</title></head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;padding:24px 12px;">
<tr><td align="center">
  <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:10px;border:1px solid #e2e8f0;">
    <tr><td style="padding:24px 28px 8px;"><img src="{{ $logo }}" width="200" alt="TTMed" style="display:block;border:0;width:200px;height:auto;"></td></tr>
    <tr><td style="padding:8px 28px 28px;font-size:15px;line-height:1.55;">@yield('body')</td></tr>
  </table>
  <p style="font-size:12px;color:#64748b;margin:14px 0 0;">TTMed · Medical management software for Trinidad and Tobago · <a href="https://ttmed.app" style="color:#64748b;">ttmed.app</a></p>
</td></tr></table>
</body></html>
