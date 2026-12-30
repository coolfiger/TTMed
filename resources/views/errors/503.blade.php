@extends('errors.layout')
@section('code', 'Maintenance')
@section('title', 'TTMed is being updated')
@section('message', 'We\'re installing an update. This usually takes a minute or two. Please try again shortly.')
@section('actions')
    <a class="btn" href="javascript:location.reload()">Try again</a>
@endsection
