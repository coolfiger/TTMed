@php
    $tenant = app(\App\Tenancy\TenantContext::class)->get();
    $brand = app(\App\Branding\Branding::class);
    $centreLogo = $brand->centreUrl('logo');
@endphp
<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $tenant?->name ?? config('app.name') }} – @yield('title', 'Sign In')</title>
    @include('partials.brand-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="h-full">
    <div class="min-h-full flex flex-col justify-center py-12 sm:px-6 lg:px-8">
        <div class="sm:mx-auto sm:w-full sm:max-w-md">
            <div class="text-center mb-6 px-4">
                @if($centreLogo)
                    <img src="{{ $centreLogo }}" alt="{{ $tenant?->name }}" class="mx-auto mb-3 max-h-24 max-w-[18rem] object-contain" data-centre-logo>
                @else
                    <img src="{{ $brand->ttmed('logo') }}" alt="TTMed, medical management software" class="mx-auto mb-4 h-20 w-auto max-w-full" data-ttmed-logo>
                @endif
                @if($tenant)
                    <h1 class="text-xl font-bold text-slate-800">{{ $tenant->name }}</h1>
                @endif
            </div>
        </div>
        <div class="mt-2 sm:mx-auto sm:w-full sm:max-w-md">
            <div class="bg-white py-8 px-4 shadow-sm ring-1 ring-slate-200 sm:rounded-lg sm:px-10">
                {{ $slot }}
            </div>
        </div>
    </div>
    @if($centreLogo)
        <p class="fixed bottom-2 right-3 text-[10px] text-slate-400 select-none" data-powered-by>Powered by TTMed</p>
    @endif
    @livewireScripts
</body>
</html>
