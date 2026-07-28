@extends('layouts.app')
@section('titulo', 'Parámetros de proforma')

@section('content')
<div class="pg-header">
    <div>
        <h1>Parámetros globales de proforma</h1>
        <div class="sub">Cambios nacionales administrados por Gerencia General</div>
    </div>
    <a class="btn btn-sec" href="{{ route('proformas.index') }}">Volver a proformas</a>
</div>

<div class="grid-2">
    <div class="card">
        <h2 style="margin-bottom:6px">Valores vigentes</h2>
        <p class="sub" style="margin-bottom:18px">
            Una proforma guarda una copia de estos valores al crearse. Los documentos anteriores nunca se recalculan.
        </p>
        @can('parametros_proforma.editar')
        <form method="POST" action="{{ route('admin.parametros-proforma.update') }}">
            @csrf @method('PUT')
            <label class="campo">
                <span>Costo por UT (Bs.)</span>
                <input name="costo_por_ut" type="number" min="0.01" step="0.01" value="{{ old('costo_por_ut', $actual->costo_por_ut) }}" required>
                @error('costo_por_ut')<small class="error">{{ $message }}</small>@enderror
            </label>
            <label class="campo">
                <span>Umbral de beneficio de referencia</span>
                <input name="umbral_beneficio" type="number" min="0.0001" step="0.0001" value="{{ old('umbral_beneficio', $actual->umbral_beneficio) }}" required>
                <small>Se conserva como dato, pero todavía no bloquea operaciones porque LKW debe confirmar la fórmula.</small>
                @error('umbral_beneficio')<small class="error">{{ $message }}</small>@enderror
            </label>
            <button class="btn btn-primario" type="submit">Guardar nuevos valores</button>
        </form>
        @endcan
    </div>

    <div class="card tabla-wrap">
        <h2 style="padding:16px 16px 8px">Historial</h2>
        <table class="tabla">
            <thead><tr><th>Desde</th><th>Hasta</th><th>C/UT</th><th>Umbral</th><th>Registró</th></tr></thead>
            <tbody>
                @foreach($historial as $registro)
                    <tr>
                        <td>{{ $registro->vigente_desde->format('d/m/Y H:i') }}</td>
                        <td>{{ $registro->vigente_hasta?->format('d/m/Y H:i') ?: 'Vigente' }}</td>
                        <td>Bs. {{ number_format((float) $registro->costo_por_ut, 2, ',', '.') }}</td>
                        <td>{{ number_format((float) $registro->umbral_beneficio, 2, ',', '.') }}</td>
                        <td>{{ $registro->creador?->name ?: 'Inicial' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
