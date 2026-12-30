@extends('errors.layout')
@section('code', 'Session expired')
@section('title', 'Your session timed out')
@section('message', 'For your patients\' privacy, TTMed signs you out after a period without activity. Sign in again to carry on.')
@section('actions')
    <a class="btn" href="{{ request()->getSchemeAndHttpHost() }}/login">Sign in again</a>
@endsection
