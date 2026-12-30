@extends('mail.patient.layout')
@section('title', $title)
@section('body')
<p style="margin:0 0 12px;">Dear {{ $patient?->full_name ?? 'patient' }},</p>
<p style="margin:0 0 12px;">Your {{ strtolower($label) }} from {{ $centre }} is attached to this email as a PDF.</p>
@if($note)<p style="margin:0 0 12px;padding:10px 14px;background:#f8fafc;border-left:3px solid #1e3a8a;white-space:pre-line;">{{ $note }}</p>@endif
<p style="margin:0 0 12px;">If you have any questions, reply to this email{{ $centrePhone ? ' or call us on ' . $centrePhone : '' }}.</p>
<p style="margin:16px 0 0;">Kind regards,<br>{{ $centre }}</p>
@endsection
