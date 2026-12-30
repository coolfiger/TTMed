@extends('mail.layout')
@section('title', 'Thank you for your interest in TTMed')
@section('body')
<h1 style="font-size:20px;margin:0 0 12px;">Thank you, {{ \Illuminate\Support\Str::before($req->contact_name, ' ') }}</h1>
@if($req->type === 'trial')
<p style="margin:0 0 12px;">Thanks for your interest in TTMed and for signing up {{ $req->centre_name }} for a free trial.</p>
<p style="margin:0 0 12px;">We'll set up your centre and email your login details to this address, usually within one business day. If we need anything from you first, we'll call you on {{ $req->phone }}.</p>
@elseif($req->type === 'contact')
<p style="margin:0 0 12px;">Thanks for getting in touch with TTMed. We've received your message and will reply to this address, usually within one business day.</p>
@else
<p style="margin:0 0 12px;">Thanks for your interest in TTMed. We've received your request for a demonstration for {{ $req->centre_name }}.</p>
<p style="margin:0 0 12px;">Someone from our team will contact you, usually within one business day, to arrange a time that suits you{{ $req->preferred_time ? ' (you mentioned: ' . $req->preferred_time . ')' : '' }}.</p>
@endif
<p style="margin:0 0 12px;">If you have questions in the meantime, call us on {{ app(\App\Platform\PlatformSettings::class)->phones() }}.</p>
<p style="margin:18px 0 0;">The TTMed team</p>
@endsection
