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
            <div class="grid-2">
                <label class="campo">
                    <span>Valor UT (USD/UT)</span>
                    <input name="valor_ut_usd" id="valorUtUsd" type="number" min="0.0001" max="999999" step="0.0001" value="{{ old('valor_ut_usd', $actual->valor_ut_usd) }}">
                    @error('valor_ut_usd')<small class="error">{{ $message }}</small>@enderror
                </label>
                <label class="campo">
                    <span>Tipo de cambio (Bs. por USD)</span>
                    <input name="tipo_cambio" id="tipoCambio" type="number" min="0.000001" max="9999" step="0.000001" value="{{ old('tipo_cambio', $actual->tipo_cambio) }}">
                    @error('tipo_cambio')<small class="error">{{ $message }}</small>@enderror
                </label>
            </div>
            <label class="campo">
                <span>Costo por UT (Bs.)</span>
                <input name="costo_por_ut" id="costoUtBs" type="number" min="0.01" step="0.01" value="{{ old('costo_por_ut', $actual->costo_por_ut) }}" required>
                <small>Con UT en USD y tipo de cambio, se calcula automáticamente. Los valores anteriores en Bs. siguen vigentes hasta configurar ambos.</small>
                @error('costo_por_ut')<small class="error">{{ $message }}</small>@enderror
            </label>
            <label class="campo">
                <span>Umbral de beneficio de referencia</span>
                <input name="umbral_beneficio" type="number" min="0.0001" step="0.0001" value="{{ old('umbral_beneficio', $actual->umbral_beneficio) }}" required>
                <small>Se conserva en cada proforma. La fórmula definitiva del indicador sigue pendiente de confirmación de LKW.</small>
                @error('umbral_beneficio')<small class="error">{{ $message }}</small>@enderror
            </label>
            <h3>Factores de reventa</h3>
            <p class="sub">Sugieren el precio como costo × factor. El jefe de taller puede modificar el precio antes de aprobar la proforma.</p>
            <div class="grid-2">
                @foreach(['repuesto' => 'Repuestos', 'lubricante' => 'Lubricantes', 'insumo_lavado' => 'Insumos y lavado', 'servicio_tercero' => 'Servicios de terceros', 'traslado' => 'Gastos de traslado'] as $tipo => $etiqueta)
                    <label class="campo"><span>{{ $etiqueta }}</span>
                        <input name="factores_reventa[{{ $tipo }}]" type="number" min="0.0001" max="9999" step="0.0001" value="{{ old('factores_reventa.'.$tipo, data_get($actual->factores_reventa, $tipo)) }}" placeholder="Sin configurar">
                        @error('factores_reventa.'.$tipo)<small class="error">{{ $message }}</small>@enderror
                    </label>
                @endforeach
            </div>
            <label class="campo"><span>Metas y objetivos de Gerencia</span>
                <textarea name="metas_objetivos" rows="4" maxlength="10000">{{ old('metas_objetivos', $actual->metas_objetivos) }}</textarea>
                @error('metas_objetivos')<small class="error">{{ $message }}</small>@enderror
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

@push('scripts')
<script>
(() => {
    const usd = document.getElementById('valorUtUsd');
    const cambio = document.getElementById('tipoCambio');
    const bs = document.getElementById('costoUtBs');
    if (!usd || !cambio || !bs) return;
    function convertir() {
        const completo = Number(usd.value) > 0 && Number(cambio.value) > 0;
        bs.readOnly = completo;
        if (completo) bs.value = (Number(usd.value) * Number(cambio.value)).toFixed(2);
    }
    usd.addEventListener('input', convertir);
    cambio.addEventListener('input', convertir);
    convertir();
})();
</script>
@endpush
