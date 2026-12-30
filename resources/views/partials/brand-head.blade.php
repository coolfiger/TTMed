{{-- Browser tab icon: the centre's when white label is on, TTMed's otherwise. --}}
@php $brandHead = app(\App\Branding\Branding::class); $brandIcon = $brandHead->centreUrl('icon'); @endphp
@if($brandIcon)
    <link rel="icon" type="image/png" href="{{ $brandIcon }}">
    <link rel="apple-touch-icon" href="{{ $brandIcon }}">
@else
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
@endif
