{{--
    TTMed error pages. Self-contained on purpose: inline styles and the logo inlined, no Vite,
    no database, so the page still renders when the thing that failed is the app itself.
--}}
@php
    $logo = @file_get_contents(public_path('images/brand/ttmed-logo.svg')) ?: '';
    $home = request()->getSchemeAndHttpHost();
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>@yield('title') – TTMed</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <style>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f8fafc;color:#0f172a;
             font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;padding:24px}
        .box{max-width:460px;width:100%;text-align:center}
        .logo svg{width:260px;max-width:80%;height:auto}
        .card{margin-top:28px;background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:28px 24px;box-shadow:0 1px 2px rgba(15,23,42,.04)}
        .code{font-size:13px;font-weight:700;letter-spacing:.12em;color:#14b3b8;text-transform:uppercase;margin:0 0 6px}
        h1{font-size:22px;line-height:1.25;margin:0 0 10px}
        p{color:#475569;font-size:15px;line-height:1.55;margin:0 0 20px}
        .btn{display:inline-block;background:#0f2747;color:#fff;text-decoration:none;padding:10px 18px;border-radius:8px;font-size:14px;font-weight:600}
        .btn:hover{background:#163a66}
        .link{display:inline-block;margin-left:14px;color:#0f2747;font-size:14px;font-weight:600;text-decoration:none}
        .foot{margin-top:18px;font-size:12px;color:#94a3b8}
    </style>
</head>
<body>
    <main class="box">
        <div class="logo">{!! $logo !!}</div>
        <div class="card">
            <p class="code">@yield('code')</p>
            <h1>@yield('title')</h1>
            <p>@yield('message')</p>
            @section('actions')
                <a class="btn" href="{{ $home }}/">Go to the start page</a>
                <a class="link" href="javascript:history.back()">Go back</a>
            @show
        </div>
        <p class="foot">@yield('foot', 'If this keeps happening, contact your practice manager or TTMed support.')</p>
    </main>
</body>
</html>
