<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('titulo', 'Acceso') · {{ config('app.name') }}</title>
    {{-- CSS versionado por fecha de modificacion: el navegador nunca sirve una
         version vieja tras un cambio (cache-busting). --}}
    <link rel="stylesheet" href="{{ asset('css/lkw.css') }}?v={{ @filemtime(public_path('css/lkw.css')) ?: '1' }}">
</head>
<body class="lkw">
    <div class="auth-wrap">
        <div class="auth-card">
            <div class="auth-top">
                <div class="logo" aria-hidden="true">LKW</div>
                <h1>{{ config('app.name') }}</h1>
                <p>LKW Bolivia · La Paz — Cochabamba — Santa Cruz</p>
            </div>
            <div class="auth-body">
                @if (session('success'))<div class="alerta alerta-ok">{{ session('success') }}</div>@endif
                @if (session('error'))<div class="alerta alerta-error">{{ session('error') }}</div>@endif
                @if ($errors->any())<div class="alerta alerta-error">{{ $errors->first() }}</div>@endif
                @yield('content')
            </div>
            <div class="auth-pie">Acceso restringido al personal autorizado de LKW Bolivia</div>
        </div>
    </div>
</body>
</html>
