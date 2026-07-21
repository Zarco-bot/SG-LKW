<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('codigo') · {{ config('app.name') }}</title>
    <style>
        body{font-family:'Segoe UI',system-ui,sans-serif;margin:0;min-height:100vh;display:flex;
            align-items:center;justify-content:center;background:#f2f4f6;color:#1f2933;text-align:center;padding:24px}
        .caja{max-width:420px}
        .cod{font-size:56px;font-weight:700;color:#1e5aa8;margin:0;line-height:1}
        h1{font-size:18px;margin:10px 0 6px}
        p{font-size:14px;color:#64707c;margin:0 0 20px}
        a{display:inline-block;background:#1e5aa8;color:#fff;text-decoration:none;padding:9px 20px;
            border-radius:6px;font-size:14px;font-weight:600;margin:4px}
        a.sec{background:#e6eaee;color:#1e5aa8}
        a:hover{filter:brightness(.94)}
    </style>
</head>
<body>
    {{--
      Destino inteligente para EVITAR BUCLES (sobre todo en 403):
      el boton lleva a un lugar valido segun el estado real del usuario.
        - Sin sesion valida            -> iniciar sesion.
        - Con sesion pero sin sucursal -> selector de sucursal.
        - Con sesion y sucursal activa -> panel principal (siempre renderiza,
          no exige permisos, por lo que nunca vuelve a 403).
    --}}
    @php
        if (! auth()->check()) {
            $destino = route('login');
            $etiqueta = 'Ir a iniciar sesion';
        } elseif (! session('sucursal_activa_id')) {
            $destino = route('sucursal.seleccionar');
            $etiqueta = 'Elegir sucursal';
        } else {
            $destino = route('home');
            $etiqueta = 'Ir a mi panel';
        }
    @endphp
    <div class="caja">
        <p class="cod">@yield('codigo')</p>
        <h1>@yield('titulo')</h1>
        <p>@yield('mensaje')</p>
        <a href="{{ $destino }}">{{ $etiqueta }}</a>
        @auth
            <a class="sec" href="{{ route('logout') }}"
               onclick="event.preventDefault();document.getElementById('salir-error').submit();">Cerrar sesion</a>
            <form id="salir-error" action="{{ route('logout') }}" method="POST" class="d-none">@csrf</form>
        @endauth
    </div>
</body>
</html>
