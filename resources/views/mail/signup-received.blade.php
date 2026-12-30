@extends('mail.layout')
@section('title', 'New ' . strtolower($req->typeLabel()))
@section('body')
<h1 style="font-size:20px;margin:0 0 12px;">New {{ strtolower($req->typeLabel()) }}: {{ $req->displayName() }}</h1>
<p style="margin:0 0 16px;">{{ $req->contact_name }} {{ ['trial' => 'signed up for a free trial', 'demo' => 'asked for a demo', 'contact' => 'sent a message'][$req->type] }} on the website.@if($req->captcha_score !== null) reCAPTCHA score {{ number_format($req->captcha_score, 1) }}.@else Not checked by reCAPTCHA.@endif</p>
<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;font-size:14px;">
@foreach($rows as $label => $value)
  @if($value !== null && $value !== '')
  <tr><td style="padding:6px 10px 6px 0;color:#64748b;vertical-align:top;width:38%;border-bottom:1px solid #f1f5f9;">{{ $label }}</td><td style="padding:6px 0;border-bottom:1px solid #f1f5f9;white-space:pre-line;">{{ $value }}</td></tr>
  @endif
@endforeach
</table>
<p style="margin:22px 0 0;"><a href="{{ $url }}" style="display:inline-block;background:#0f2747;color:#ffffff;text-decoration:none;padding:11px 20px;border-radius:8px;font-weight:bold;">{{ $req->type === 'trial' ? 'Review and approve' : 'Open in TTMed' }}</a></p>
@endsection
