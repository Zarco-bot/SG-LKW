@extends('layouts.app')
@section('titulo', 'Mi trabajo de hoy')

@section('content')
@php $u = auth()->user(); @endphp

<div class="pg-header">
    <div>
        <h1>Mi trabajo de hoy</h1>
        <div class="sub">
            {{ $u->name }} · {{ $u->rol_label }}
            @if($u->enVistaNacional()) · Vista nacional de solo consulta
            @elseif($sucursalActiva) · {{ $sucursalActiva->nombre }} @endif
        </div>
    </div>
</div>

@can('usuarios.ver')
<div class="sub" style="font-size:12px;text-transform:uppercase;letter-spacing:.05em;color:var(--tx-suave);font-weight:700;margin:8px 0">Administracion</div>
<div class="accesos">
    @can('usuarios.ver')
    <a class="acceso" href="{{ route('admin.usuarios.index') }}">
        <div class="ic"><x-icon name="users"/></div>
        <h3>Usuarios</h3><p>Cuentas, roles y sucursales de esta sucursal</p>
    </a>
    @endcan
    @can('roles.ver')
    <a class="acceso" href="{{ route('admin.roles.index') }}">
        <div class="ic"><x-icon name="shield"/></div>
        <h3>Roles y permisos</h3><p>Perfiles de acceso dinamicos</p>
    </a>
    @endcan
    @can('sucursales.ver')
    <a class="acceso" href="{{ route('admin.sucursales.index') }}">
        <div class="ic"><x-icon name="building"/></div>
        <h3>Sucursales</h3><p>Datos de las tres sucursales</p>
    </a>
    @endcan
    @can('auditoria.ver')
    <a class="acceso" href="{{ route('admin.auditoria.index') }}">
        <div class="ic"><x-icon name="list"/></div>
        <h3>Auditoria</h3><p>Bitacora de accesos y cambios</p>
    </a>
    @endcan
</div>
@endcan

@if($u->can('proformas.ver') || $u->can('ordenes_servicio.ver'))
<div class="sub" style="font-size:12px;text-transform:uppercase;letter-spacing:.05em;color:var(--tx-suave);font-weight:700;margin:18px 0 8px">Fase 1 · Servicio</div>
<div class="accesos">
    @can('ordenes_servicio.crear')
    <a class="acceso" href="{{ route('ordenes-servicio.create') }}">
        <div class="ic"><x-icon name="edit"/></div>
        <h3>Nueva atención</h3>
        <p>Abrir la OS con los datos del cliente y preparar la primera proforma</p>
    </a>
    @endcan
    @can('proformas.ver')
    <a class="acceso" href="{{ route('proformas.index') }}">
        <div class="ic"><x-icon name="edit"/></div>
        <h3>Proformas</h3>
        <p>Crear, corregir y acordar la proforma inicial con el cliente</p>
        <span class="badge-fase" style="color:var(--azul);background:var(--azul-s);border-color:#cfe0f3">Módulo funcional</span>
    </a>
    @endcan
    @can('ordenes_servicio.ver')
    <a class="acceso" href="{{ route('ordenes-servicio.index') }}">
        <div class="ic"><x-icon name="truck"/></div>
        <h3>Órdenes de servicio</h3>
        <p>Seguir cada atención desde el primer acuerdo hasta el cierre del servicio</p>
        <span class="badge-fase" style="color:#815000;background:#fff1d4;border-color:#e7b85d">Corte inicial con orden de prueba</span>
    </a>
    @endcan
</div>
@endif

<div class="sub" style="font-size:12px;text-transform:uppercase;letter-spacing:.05em;color:var(--tx-suave);font-weight:700;margin:18px 0 8px">Siguientes cortes del sistema</div>
<div class="accesos">
    @foreach(['Almacen' => 'Repuestos, lubricantes e insumos','Caja y contabilidad' => 'Cobros, gastos y arqueo','Reportes' => 'Indicadores por tipo de usuario'] as $t => $d)
        <div class="acceso futuro" title="Disponible en una fase posterior">
            <div class="ic"><x-icon name="clock"/></div>
            <h3>{{ $t }}</h3><p>{{ $d }}</p>
            <span class="badge-fase">Disponible en una fase posterior</span>
        </div>
    @endforeach
</div>
@endsection
