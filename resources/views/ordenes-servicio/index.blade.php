@extends('layouts.app')
@section('titulo', 'Órdenes de servicio')
@section('contenido-class', 'contenido-os')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/ordenes-servicio.css') }}?v={{ @filemtime(public_path('css/ordenes-servicio.css')) ?: '1' }}">
@endpush

@section('content')
<div class="pg-header">
    <div>
        <h1>Órdenes de servicio</h1>
        <div class="sub">{{ $sucursal?->nombre ?: 'Vista nacional — solo consulta' }} · Proceso de taller</div>
    </div>
    @can('ordenes_servicio.crear')
        <a class="btn btn-primario" href="{{ route('ordenes-servicio.create') }}">+ Nueva atención</a>
    @endcan
</div>

<div class="card os-filtros">
    <form method="GET" action="{{ route('ordenes-servicio.index') }}" class="filtros">
        <label class="campo os-busqueda">
            <span>Buscar</span>
            <input name="q" value="{{ request('q') }}" placeholder="Número, cliente, empresa, placa o chasis">
        </label>
        <label class="campo os-estado-filtro">
            <span>Estado</span>
            <select name="estado">
                <option value="">Todos</option>
                @foreach($estados as $estado)
                    <option value="{{ $estado }}" @selected(request('estado') === $estado)>
                        {{ \Illuminate\Support\Str::headline($estado) }}
                    </option>
                @endforeach
            </select>
        </label>
        <button class="btn btn-sec" type="submit">Filtrar</button>
        @if(request()->hasAny(['q', 'estado']))
            <a class="btn btn-link" href="{{ route('ordenes-servicio.index') }}">Limpiar</a>
        @endif
    </form>
</div>

<div class="card tabla-wrap">
    <table class="tabla os-tabla">
        <thead>
            <tr>
                <th>Orden de servicio</th>
                <th>Recepción</th>
                <th>Cliente</th>
                <th>Camión</th>
                <th>Proceso</th>
                <th>Entrega estimada</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse($ordenes as $orden)
                @php
                    $claseEstado = match($orden->estado) {
                        \App\Models\OrdenServicio::EN_MANTENIMIENTO => 'e-azul',
                        \App\Models\OrdenServicio::LISTA_CIERRE => 'e-amar',
                        \App\Models\OrdenServicio::CERRADA => 'e-verde',
                        \App\Models\OrdenServicio::ANULADA => 'e-rojo',
                        default => 'e-gris',
                    };
                @endphp
                <tr class="{{ $orden->es_prueba ? 'os-fila-prueba' : '' }}">
                    <td>
                        <a href="{{ route('ordenes-servicio.show', $orden) }}"><b>{{ $orden->numero }}</b></a>
                        <div class="sub">{{ $orden->nombre ?: 'Orden de servicio' }}</div>
                        @if($orden->es_prueba)<span class="os-demo-tag">DATOS DE PRUEBA</span>@endif
                    </td>
                    <td>{{ $orden->fecha_recepcion?->format('d/m/Y') ?: 'Sin recepción' }}</td>
                    <td>
                        <b>{{ $orden->cliente_empresa ?: $orden->cliente_nombre }}</b>
                        @if($orden->cliente_empresa)<div class="sub">{{ $orden->cliente_nombre }}</div>@endif
                    </td>
                    <td>
                        <b>{{ $orden->vehiculo_placa ?: 'Sin placa' }}</b>
                        <div class="sub">{{ trim($orden->vehiculo_marca_serie.' '.$orden->vehiculo_modelo) }}</div>
                    </td>
                    <td><span class="estado {{ $claseEstado }}">{{ $orden->estado_label }}</span></td>
                    <td>{{ $orden->fecha_estimada_entrega?->format('d/m/Y') ?: 'Por definir' }}</td>
                    <td class="num"><a class="btn btn-sec btn-sm" href="{{ route('ordenes-servicio.show', $orden) }}">Abrir expediente</a></td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="vacio grande">
                        <b>No hay órdenes de servicio en esta sucursal.</b>
                        <div>La primera se abrirá cuando el cliente acepte una proforma inicial.</div>
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div style="margin-top:14px">{{ $ordenes->links() }}</div>
@endsection
