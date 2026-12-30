@extends('mail.layout')
@section('title', 'Your TTMed free trial is ready')
@section('body')
<h1 style="font-size:20px;margin:0 0 12px;">Your TTMed trial is ready</h1>
<p style="margin:0 0 14px;">Hi {{ \Illuminate\Support\Str::before($req->contact_name, ' ') }}, {{ $tenant->name }} is set up on TTMed. Your free trial runs until {{ $ends->format('j F Y') }}.</p>
<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;font-size:14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;">
  <tr><td style="padding:10px 14px;color:#64748b;width:40%;">Your centre's address</td><td style="padding:10px 14px;"><a href="{{ $loginUrl }}" style="color:#0f2747;font-weight:bold;">{{ $loginUrl }}</a></td></tr>
  <tr><td style="padding:10px 14px;color:#64748b;">Username</td><td style="padding:10px 14px;font-family:Consolas,monospace;font-size:15px;">{{ $username }}</td></tr>
  <tr><td style="padding:10px 14px;color:#64748b;">Temporary password</td><td style="padding:10px 14px;font-family:Consolas,monospace;font-size:15px;">{{ $password }}</td></tr>
</table>
<p style="margin:16px 0 12px;">You'll be asked to choose your own password the first time you sign in. Keep it private: your account can see patient records.</p>
<p style="margin:0 0 20px;"><a href="{{ $loginUrl }}" style="display:inline-block;background:#0f2747;color:#ffffff;text-decoration:none;padding:11px 20px;border-radius:8px;font-weight:bold;">Sign in to TTMed</a></p>
<p style="margin:0 0 12px;">Once you're in, Settings is where you add your branches, staff and services. If you'd like a hand getting started, call us on {{ app(\App\Platform\PlatformSettings::class)->phones() }}.</p>
<p style="margin:18px 0 0;">The TTMed team</p>
@endsection
