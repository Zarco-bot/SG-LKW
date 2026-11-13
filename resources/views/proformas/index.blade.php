@extends('layouts.app')
@section('titulo', 'Proformas')

@section('content')
<div class="pg-header">
    <div>
        <h1>Proformas de servicio</h1>
        <div class="sub">{{ $sucursal?->nombre ?: 'Vista nacional — solo consulta' }} · Proformas del proceso de servicio</div>
    </div>
    @can('proformas.crear')
        <a class="btn btn-primario" href="{{ route('proformas.create') }}">+ Nueva proforma</a>
    @endcan
</div>

<div class="card" style="margin-bottom:14px">
    <form method="GET" action="{{ route('proformas.index') }}" class="filtros">
        <label class="campo" style="min-width:280px;flex:1">
            <span>Buscar</span>
            <input name="q" value="{{ request('q') }}" placeholder="Número, cliente, empresa, placa o chasis">
        </label>
        <label class="campo" style="min-width:210px">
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
            <a class="btn btn-link" href="{{ route('proformas.index') }}">Limpiar</a>
        @endif
    </form>
</div>

<div class="card tabla-wrap">
    <table class="tabla">
        <thead>
            <tr>
                <th>Proforma</th>
                <th>Fecha</th>
                <th>Cliente</th>
                <th>Camión</th>
                <th>Estado</th>
                <th style="text-align:right">Total</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse($proformas as $proforma)
                <tr>
                    <td><a href="{{ route('proformas.show', $proforma) }}"><b>{{ $proforma->numero }}</b></a></td>
                    <td>{{ $proforma->fecha->format('d/m/Y') }}</td>
                    <td>
                        <b>{{ $proforma->cliente_empresa ?: $proforma->cliente_nombre }}</b>
                        @if($proforma->cliente_empresa)
                            <div class="sub">{{ $proforma->cliente_nombre }}</div>
                        @endif
                    </td>
                    <td>
                        <b>{{ $proforma->vehiculo_placa ?: 'Sin placa' }}</b>
                        <div class="sub">{{ trim($proforma->vehiculo_marca_serie.' '.$proforma->vehiculo_modelo) }}</div>
                    </td>
                    <td><span class="estado estado-{{ $proforma->estado }}">{{ $proforma->estado_label }}</span></td>
                    <td style="text-align:right;font-variant-numeric:tabular-nums"><b>Bs. {{ number_format((float) $proforma->total, 2, ',', '.') }}</b></td>
                    <td style="text-align:right">
                        <a class="btn btn-sec btn-sm" href="{{ route('proformas.show', $proforma) }}">Abrir</a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="vacio">
                        <b>No hay proformas en esta sucursal.</b>
                        <div>La primera se crea desde “Nueva proforma”.</div>
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div style="margin-top:14px">{{ $proformas->links() }}</div>
@endsection
