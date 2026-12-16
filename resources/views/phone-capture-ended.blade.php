<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ !empty($finished) ? 'All done' : 'Link ended' }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="bg-slate-100 min-h-screen flex items-center justify-center px-6 text-center text-slate-800">
    <div>
        @if(!empty($finished))
            <div class="mx-auto w-14 h-14 rounded-full bg-emerald-100 text-emerald-600 text-2xl flex items-center justify-center">✓</div>
            <h1 class="mt-4 text-xl font-bold">All done</h1>
            <p class="mt-2 text-slate-600">The documents are on the patient's file. You can close this page.</p>
        @else
            <h1 class="text-xl font-bold">This link has ended</h1>
            <p class="mt-2 text-slate-600">For safety, these links only work for a short time. Ask reception to show a new QR code.</p>
        @endif
    </div>
</body>
</html>
