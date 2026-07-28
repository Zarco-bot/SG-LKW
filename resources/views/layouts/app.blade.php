<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('titulo', 'Panel') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/lkw.css') }}?v={{ @filemtime(public_path('css/lkw.css')) ?: '1' }}">
    @stack('styles')
</head>
@php
    $u = auth()->user();
    $sucursales = $u->sucursalesAutorizadas();
    $sucActiva = \App\Models\Sucursal::find(session('sucursal_activa_id'));
@endphp
<body class="lkw @yield('body-class')">
<div class="lay">
    <div class="backdrop" id="bd" onclick="cerrarMenu()"></div>

    {{-- ===== Menu lateral: solo lo que el permiso autoriza ===== --}}
    <aside class="sidebar" id="sb" aria-label="Menu principal">
        <div class="sidebar-marca"><span class="logo">LKW</span> LKW Bolivia</div>
        <nav class="sidebar-nav">
            <a href="{{ route('home') }}" class="nav-link {{ request()->routeIs('home') ? 'activo' : '' }}">
                <x-icon name="home"/> Mi trabajo de hoy
            </a>

            @if($u->can('proformas.ver') || $u->can('ordenes_servicio.ver'))
                <div class="sidebar-grupo">Servicio</div>
                @can('proformas.ver')
                    <a href="{{ route('proformas.index') }}"
                       class="nav-link {{ request()->routeIs('proformas.*') ? 'activo' : '' }}">
                        <x-icon name="edit"/> Proformas
                    </a>
                @endcan
                @can('ordenes_servicio.ver')
                    <a href="{{ route('ordenes-servicio.index') }}"
                       class="nav-link {{ request()->routeIs('ordenes-servicio.*') ? 'activo' : '' }}">
                        <x-icon name="truck"/> Órdenes de servicio
                    </a>
                @endcan
            @endif

            @if($u->can('usuarios.ver') || $u->can('roles.ver') || $u->can('sucursales.ver') || $u->can('auditoria.ver') || $u->can('parametros_proforma.ver'))
                <div class="sidebar-grupo">Administracion</div>
                @can('usuarios.ver')
                    <a href="{{ route('admin.usuarios.index') }}" class="nav-link {{ request()->routeIs('admin.usuarios.*') ? 'activo' : '' }}">
                        <x-icon name="users"/> Usuarios
                    </a>
                @endcan
                @can('roles.ver')
                    <a href="{{ route('admin.roles.index') }}" class="nav-link {{ request()->routeIs('admin.roles.*') ? 'activo' : '' }}">
                        <x-icon name="shield"/> Roles y permisos
                    </a>
                @endcan
                @can('sucursales.ver')
                    <a href="{{ route('admin.sucursales.index') }}" class="nav-link {{ request()->routeIs('admin.sucursales.*') ? 'activo' : '' }}">
                        <x-icon name="building"/> Sucursales
                    </a>
                @endcan
                @can('auditoria.ver')
                    <a href="{{ route('admin.auditoria.index') }}" class="nav-link {{ request()->routeIs('admin.auditoria.*') ? 'activo' : '' }}">
                        <x-icon name="list"/> Auditoria
                    </a>
                @endcan
                @can('parametros_proforma.ver')
                    <a href="{{ route('admin.parametros-proforma.index') }}" class="nav-link {{ request()->routeIs('admin.parametros-proforma.*') ? 'activo' : '' }}">
                        <x-icon name="edit"/> Parámetros de proforma
                    </a>
                @endcan
            @endif

            {{-- Módulos que todavía no forman parte del corte funcional actual. --}}
            <div class="sidebar-grupo">Proximas fases</div>
            @foreach(['Almacen','Caja','Reportes'] as $mod)
                <span class="nav-link desactivado" title="Disponible en una fase posterior">
                    <x-icon name="clock"/> {{ $mod }}
                </span>
            @endforeach
        </nav>
        <div class="sidebar-pie">{{ $u->name }} · {{ $u->rol_label }}</div>
    </aside>

    <div class="principal">
        {{-- ===== Barra superior ===== --}}
        <header class="topbar">
            <button class="hamb" onclick="abrirMenu()" aria-label="Abrir menu"><x-icon name="menu"/></button>
            <div class="titulo">@yield('titulo', 'Panel')</div>

            {{-- Sucursal activa + cambio (solo entre las autorizadas; sin "Todas"). --}}
            @if($sucursales->count() > 1)
                <details class="dd">
                    <summary class="chip" role="button" aria-haspopup="menu">
                        <x-icon name="building" style="width:15px;height:15px"/>
                        <span class="ciudad">{{ $sucActiva?->nombre ?? 'Sucursal' }}</span>
                        <x-icon name="chevron" style="width:14px;height:14px"/>
                    </summary>
                    <div class="dd-menu" role="menu">
                        <div class="dd-cabeza"><b>Cambiar de sucursal</b><span>Solo tus sucursales autorizadas</span></div>
                        @foreach($sucursales as $s)
                            <form method="POST" action="{{ route('sucursal.guardar') }}">
                                @csrf
                                <input type="hidden" name="sucursal_id" value="{{ $s->id }}">
                                <button type="submit" @if($sucActiva?->id === $s->id) style="font-weight:700" @endif>
                                    <x-icon name="building" style="width:15px;height:15px"/> {{ $s->nombre }}
                                </button>
                            </form>
                        @endforeach
                    </div>
                </details>
            @else
                <span class="chip"><x-icon name="building" style="width:15px;height:15px"/>
                    <span class="ciudad">{{ $sucActiva?->nombre ?? 'Sucursal' }}</span></span>
            @endif

            <details class="dd">
                <summary class="menu-user" role="button" aria-haspopup="menu">
                    <x-icon name="user" style="width:16px;height:16px"/>
                    <span class="ciudad">{{ $u->name }}</span>
                    <x-icon name="chevron" style="width:14px;height:14px"/>
                </summary>
                <div class="dd-menu" role="menu">
                    <div class="dd-cabeza"><b>{{ $u->name }}</b><span>{{ $u->email }}</span></div>
                    <a href="{{ route('perfil') }}"><x-icon name="user" style="width:15px;height:15px"/> Mi perfil</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit"><x-icon name="logout" style="width:15px;height:15px"/> Cerrar sesion</button>
                    </form>
                </div>
            </details>
        </header>

        <main class="contenido @yield('contenido-class')">
            @if (session('success'))<div class="alerta alerta-ok">{{ session('success') }}</div>@endif
            @if (session('error'))<div class="alerta alerta-error">{{ session('error') }}</div>@endif
            @if (session('info'))<div class="alerta alerta-info">{{ session('info') }}</div>@endif
            @if (session('warning'))<div class="alerta alerta-aviso">{{ session('warning') }}</div>@endif
            @yield('content')
        </main>
    </div>
</div>
<script>
function abrirMenu(){document.getElementById('sb').classList.add('abierta');document.getElementById('bd').classList.add('visible');}
function cerrarMenu(){document.getElementById('sb').classList.remove('abierta');document.getElementById('bd').classList.remove('visible');}
// Cerrar dropdowns al hacer clic fuera
document.addEventListener('click',function(e){
  document.querySelectorAll('details.dd[open]').forEach(function(d){ if(!d.contains(e.target)) d.removeAttribute('open'); });
});
</script>
@stack('scripts')
</body>
</html>
