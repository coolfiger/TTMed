@extends('errors.layout')
@section('code', 'Not found')
@section('title', 'Medical centre not found')
@section('message', 'This address doesn\'t match any medical centre on TTMed. Check the spelling of your centre\'s address.')
@section('actions')
    <a class="btn" href="https://ttmed.app">Go to ttmed.app</a>
@endsection
