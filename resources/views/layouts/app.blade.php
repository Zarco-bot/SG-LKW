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
    {{--
        El menu es el mismo en toda la aplicacion. En las pantallas de documento
        (proforma y orden de servicio) el CSS lo reduce a un riel de iconos y el
        boton de menu lo despliega superpuesto, sin quitarle ancho a la hoja.
        Por eso cada etiqueta va envuelta en .etq: es lo unico que se oculta.
    --}}
    <aside class="sidebar" id="sb" aria-label="Menu principal">
        <div class="sidebar-marca"><span class="logo">LKW</span> <span class="etq">LKW Bolivia</span></div>
        <nav class="sidebar-nav">
            <a href="{{ route('home') }}" title="Mi trabajo de hoy"
               class="nav-link {{ request()->routeIs('home') ? 'activo' : '' }}">
                <x-icon name="home"/> <span class="etq">Mi trabajo de hoy</span>
            </a>

            @if($u->can('proformas.ver') || $u->can('ordenes_servicio.ver'))
                <div class="sidebar-grupo">Servicio</div>
                @can('proformas.ver')
                    <a href="{{ route('proformas.index') }}" title="Proformas"
                       class="nav-link {{ request()->routeIs('proformas.*') ? 'activo' : '' }}">
                        <x-icon name="edit"/> <span class="etq">Proformas</span>
                    </a>
                @endcan
                @can('ordenes_servicio.ver')
                    <a href="{{ route('ordenes-servicio.index') }}" title="Órdenes de servicio"
                       class="nav-link {{ request()->routeIs('ordenes-servicio.*') ? 'activo' : '' }}">
                        <x-icon name="truck"/> <span class="etq">Órdenes de servicio</span>
                    </a>
                @endcan
            @endif

            @if($u->can('usuarios.ver') || $u->can('roles.ver') || $u->can('sucursales.ver') || $u->can('auditoria.ver') || $u->can('parametros_proforma.ver') || $u->can('roles.editar'))
                <div class="sidebar-grupo">Administracion</div>
                @can('usuarios.ver')
                    <a href="{{ route('admin.usuarios.index') }}" title="Usuarios" class="nav-link {{ request()->routeIs('admin.usuarios.*') ? 'activo' : '' }}">
                        <x-icon name="users"/> <span class="etq">Usuarios</span>
                    </a>
                @endcan
                @can('roles.ver')
                    <a href="{{ route('admin.roles.index') }}" title="Roles y permisos" class="nav-link {{ request()->routeIs('admin.roles.*') ? 'activo' : '' }}">
                        <x-icon name="shield"/> <span class="etq">Roles y permisos</span>
                    </a>
                @endcan
                @can('sucursales.ver')
                    <a href="{{ route('admin.sucursales.index') }}" title="Sucursales" class="nav-link {{ request()->routeIs('admin.sucursales.*') ? 'activo' : '' }}">
                        <x-icon name="building"/> <span class="etq">Sucursales</span>
                    </a>
                @endcan
                @can('auditoria.ver')
                    <a href="{{ route('admin.auditoria.index') }}" title="Auditoria" class="nav-link {{ request()->routeIs('admin.auditoria.*') ? 'activo' : '' }}">
                        <x-icon name="list"/> <span class="etq">Auditoria</span>
                    </a>
                @endcan
                @can('parametros_proforma.ver')
                    <a href="{{ route('admin.parametros-proforma.index') }}" title="Parámetros de proforma" class="nav-link {{ request()->routeIs('admin.parametros-proforma.*') ? 'activo' : '' }}">
                        <x-icon name="edit"/> <span class="etq">Parámetros de proforma</span>
                    </a>
                @endcan
                @can('roles.editar')
                    <a href="{{ route('admin.solicitudes-permisos.index') }}" title="Solicitudes de autorización" class="nav-link {{ request()->routeIs('admin.solicitudes-permisos.*') ? 'activo' : '' }}">
                        <x-icon name="list"/> <span class="etq">Solicitudes de autorización</span>
                    </a>
                @endcan
            @endif

            <a href="{{ route('permisos.solicitudes.create') }}" title="Solicitar autorización" class="nav-link {{ request()->routeIs('permisos.solicitudes.*') ? 'activo' : '' }}">
                <x-icon name="shield"/> <span class="etq">Solicitar autorización</span>
            </a>

            {{-- Módulos que todavía no forman parte del corte funcional actual. --}}
            <div class="sidebar-grupo">Proximas fases</div>
            @foreach(['Almacen','Caja','Reportes'] as $mod)
                <span class="nav-link desactivado" title="Disponible en una fase posterior">
                    <x-icon name="clock"/> <span class="etq">{{ $mod }}</span>
                </span>
            @endforeach
        </nav>
        <div class="sidebar-pie"><span class="etq">{{ $u->name }} · {{ $u->rol_label }}</span></div>
    </aside>

    <div class="principal">
        {{-- ===== Barra superior ===== --}}
        <header class="topbar">
            <button class="hamb" type="button" onclick="abrirMenu()" aria-label="Abrir menu"
                    aria-controls="sb" aria-expanded="false" id="botonMenu"><x-icon name="menu"/></button>
            <div class="titulo">@yield('titulo', 'Panel')</div>

            {{-- Sucursal activa o vista nacional de consulta elegida expresamente. --}}
            @if($sucursales->count() > 1 || $u->esNacional())
                <details class="dd">
                    <summary class="chip" role="button" aria-haspopup="menu">
                        <x-icon name="building" style="width:15px;height:15px"/>
                        <span class="ciudad">{{ $u->enVistaNacional() ? 'Vista nacional — consulta' : ($sucActiva?->nombre ?? 'Sucursal') }}</span>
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
                        @if($u->esNacional())
                            <form method="POST" action="{{ route('sucursal.guardar') }}">
                                @csrf
                                <input type="hidden" name="contexto" value="nacional">
                                <button type="submit"><x-icon name="building" style="width:15px;height:15px"/> Vista nacional — solo consulta</button>
                            </form>
                        @endif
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
            @if($u->enVistaNacional())
                <div class="alerta alerta-info">Vista nacional de solo consulta. Para crear o modificar información, elige una sucursal.</div>
            @endif
            @if (session('success'))<div class="alerta alerta-ok">{{ session('success') }}</div>@endif
            @if (session('error'))<div class="alerta alerta-error">{{ session('error') }}</div>@endif
            @if (session('info'))<div class="alerta alerta-info">{{ session('info') }}</div>@endif
            @if (session('warning'))<div class="alerta alerta-aviso">{{ session('warning') }}</div>@endif
            @yield('content')
        </main>
    </div>
</div>
<script>
function abrirMenu(){
  document.getElementById('sb').classList.add('abierta');
  document.getElementById('bd').classList.add('visible');
  document.getElementById('botonMenu')?.setAttribute('aria-expanded','true');
  document.querySelector('#sb .nav-link')?.focus();
}
function cerrarMenu(){
  var menu=document.getElementById('sb');
  var estaba=menu.classList.contains('abierta');
  menu.classList.remove('abierta');
  document.getElementById('bd').classList.remove('visible');
  var boton=document.getElementById('botonMenu');
  boton?.setAttribute('aria-expanded','false');
  // El foco vuelve al boton que abrio el menu, no al principio de la pagina.
  if(estaba && boton && !boton.disabled) boton.focus();
}
// El menu superpuesto se cierra al elegir una opcion o con Escape.
document.getElementById('sb')?.addEventListener('click',function(e){
  if(e.target.closest('a')) cerrarMenu();
});
document.addEventListener('keydown',function(e){
  if(e.key!=='Escape') return;
  cerrarMenu();
  document.querySelectorAll('details.dd[open]').forEach(function(d){ d.removeAttribute('open'); });
});
// Cerrar dropdowns al hacer clic fuera
document.addEventListener('click',function(e){
  document.querySelectorAll('details.dd[open]').forEach(function(d){ if(!d.contains(e.target)) d.removeAttribute('open'); });
});
</script>
@stack('scripts')
</body>
</html>
