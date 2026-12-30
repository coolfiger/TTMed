@extends('mail.patient.layout')
@section('title', 'Thank you for your visit')
@php
    $h = 'font-size:13px;font-weight:bold;text-transform:uppercase;letter-spacing:.5px;color:#1e3a8a;margin:22px 0 8px;';
    $money = fn ($c) => 'TT$' . number_format($c / 100, 2);
@endphp
@section('body')
<p style="margin:0 0 12px;">Dear {{ $patient->full_name }},</p>
<p style="margin:0 0 12px;">Thank you for visiting {{ $centre }} today. Here is a summary of your visit for your records.</p>
@if($message)<p style="margin:0 0 12px;white-space:pre-line;">{{ $message }}</p>@endif

@if($appointments->isNotEmpty())
  <p style="{{ $h }}">Your next {{ $appointments->count() === 1 ? 'appointment' : 'appointments' }}</p>
  @foreach($appointments as $a)
    <p style="margin:0 0 6px;padding:10px 14px;background:#eff6ff;border-radius:8px;"><strong>{{ $a->appointment_date->format('l, j F Y') }}</strong>@if($a->appointment_time) at <strong>{{ \Illuminate\Support\Carbon::parse($a->appointment_time)->format('g:i A') }}</strong>@endif
      @if($a->doctor?->staffProfile)<br>with Dr. {{ $a->doctor->staffProfile->full_name }}@endif@if($a->branch) at {{ $a->branch->name }}@endif</p>
  @endforeach
@elseif($follow_up)
  <p style="{{ $h }}">Your next visit</p>
  <p style="margin:0 0 6px;padding:10px 14px;background:#eff6ff;border-radius:8px;">Your doctor would like to see you again around <strong>{{ $follow_up->target_date->format('j F Y') }}</strong>@if($follow_up->reason) for {{ $follow_up->reason }}@endif. Please call us to book a time.</p>
@endif

@if(!empty($instructions))
  <p style="{{ $h }}">Your doctor's recommendations</p>
  <ul style="margin:0;padding-left:20px;">@foreach($instructions as $line)<li style="margin-bottom:4px;">{{ $line }}</li>@endforeach</ul>
@endif

@if(!empty($medicines))
  <p style="{{ $h }}">Medicines prescribed</p>
  <ul style="margin:0;padding-left:20px;">@foreach($medicines as $m)<li style="margin-bottom:4px;">{{ $m }}</li>@endforeach</ul>
  <p style="margin:6px 0 0;font-size:13px;color:#64748b;">Take your medicines exactly as prescribed. The prescription itself is attached.</p>
@endif

@if($paid || $due)
  <p style="{{ $h }}">Your bill</p>
  <p style="margin:0;">Paid today: <strong>{{ $money($paid) }}</strong>@if($due > 0) · Balance still due: <strong>{{ $money($due) }}</strong>@endif</p>
@endif

@if($attachmentNames)
  <p style="margin:18px 0 0;font-size:13px;color:#64748b;">Attached: {{ implode(', ', $attachmentNames) }}</p>
@endif

<p style="margin:20px 0 0;">If you have questions about your visit, reply to this email{{ $centrePhone ? ' or call us on ' . $centrePhone : '' }}. If you feel worse or have new symptoms, contact us or seek urgent care.</p>
<p style="margin:16px 0 0;">Wishing you good health,<br>{{ $centre }}</p>
@endsection
