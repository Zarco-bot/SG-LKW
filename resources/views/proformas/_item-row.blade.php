@php
    $dato = fn (string $campo, mixed $predeterminado = '') => $item[$campo] ?? $predeterminado;
    $prefijo = "items[{$key}]";
    $decision = (string) $dato('decision_cliente', 'pendiente');

    // Una fila heredada pertenece a un acuerdo ya firmado. Se muestra completa,
    // en verde y bloqueada, y NO lleva atributos name: el servidor conserva
    // esas filas por su cuenta y nunca deben llegar desde el formulario.
    $heredado = (bool) $dato('es_heredado', false);
    $itemId = $dato('id');
    $desbloqueos = $desbloqueos ?? collect();
    $puedeAutorizar = $puedeAutorizar ?? false;
    $solicitud = $itemId ? $desbloqueos->get($itemId) : null;
    $moneda = fn ($v) => number_format((float) $v, 2, ',', '.');
@endphp

@if($heredado)
    <tr class="pf-calc-row pf-row-heredada" data-tipo="{{ $tipo }}" data-decision="aceptado" data-heredado="1">
        <td class="pf-row-number"><span class="pf-row-number-label">{{ $numero ?? 1 }}</span></td>
        <td>
            <span class="pf-heredado-texto">{{ $dato('descripcion') }}</span>
            <span class="pf-heredado-marca">
                <x-icon name="lock" style="width:10px;height:10px"/> Aprobado
                @if($dato('proforma_numero') || $dato('origen_numero'))
                    · {{ $dato('proforma_numero', $dato('origen_numero')) }}
                @endif
            </span>
        </td>

        @if($tipo === 'mano_obra')
            <td class="pf-number">{{ $dato('ut') }}</td>
            <td>{{ $dato('codigo_vw') }}</td>
            <td>{{ $dato('codigo_lkw') }}</td>
            <td class="pf-number">{{ $moneda($dato('precio_unitario', $costoPorUt)) }}</td>
            <td class="pf-number pf-total-fijo">{{ $moneda($dato('total')) }}</td>
        @elseif($tipo === 'repuesto')
            <td class="pf-number">{{ $dato('cantidad') }}</td>
            <td>{{ $dato('unidad') }}</td>
            <td>{{ $dato('codigo_lkw') }}</td>
            <td class="pf-number">{{ $moneda($dato('precio_unitario')) }}</td>
            <td class="pf-number pf-total-fijo">{{ $moneda($dato('total')) }}</td>
            <td class="pf-internal">{{ $dato('estado_compra') }}</td>
            <td class="pf-internal pf-number">{{ $dato('cotizacion_hansa') ? $moneda($dato('cotizacion_hansa')) : '' }}</td>
            <td class="pf-internal pf-number">{{ $dato('cotizacion_covimor') ? $moneda($dato('cotizacion_covimor')) : '' }}</td>
            <td class="pf-internal">{{ $dato('proveedor_elegido') }}</td>
            <td class="pf-internal pf-number">{{ $dato('costo_compra_unitario') ? $moneda($dato('costo_compra_unitario')) : '' }}</td>
        @else
            <td class="pf-number">{{ $dato('cantidad') }}</td>
            <td>{{ $dato('unidad') }}</td>
            <td>{{ $dato('codigo_lkw') }}</td>
            <td class="pf-number">{{ $moneda($dato('precio_unitario')) }}</td>
            <td class="pf-number pf-total-fijo">{{ $moneda($dato('total')) }}</td>
        @endif

        <td class="no-print pf-celda-candado">
            @if($solicitud && $solicitud->estaPendiente())
                <span class="pf-desbloqueo-estado esperando" title="{{ $solicitud->motivo }}">Esperando autorización</span>
            @elseif($solicitud && $solicitud->estado === \App\Models\ProformaItemDesbloqueo::RECHAZADA)
                <span class="pf-desbloqueo-estado rechazado" title="{{ $solicitud->observacion_resolucion }}">Cambio rechazado</span>
            @elseif(! $soloLectura && $itemId)
                <button type="button" class="pf-pedir-desbloqueo" data-item="{{ $itemId }}"
                        data-descripcion="{{ $dato('descripcion') }}"
                        title="Pedir autorización para cambiar este trabajo aprobado"
                        aria-label="Pedir autorización para cambiar este trabajo aprobado">
                    <x-icon name="lock" style="width:13px;height:13px"/>
                </button>
            @endif
        </td>
    </tr>

@else
<tr class="pf-calc-row {{ $decision === 'rechazado' ? 'pf-row-rejected' : '' }}"
    data-tipo="{{ $tipo }}" data-decision="{{ $decision }}">
    <td class="pf-row-number">
        <span class="pf-row-number-label">{{ $numero ?? 1 }}</span>
        @if($itemId)
            <input type="hidden" name="{{ $prefijo }}[id]" value="{{ $itemId }}" @disabled($soloLectura)>
        @endif
        <input type="hidden" name="{{ $prefijo }}[decision_cliente]" value="{{ $dato('decision_cliente', 'pendiente') }}" @disabled($soloLectura)>
    </td>
    <td>
        <input type="hidden" name="{{ $prefijo }}[tipo]" value="{{ $tipo }}" @disabled($soloLectura)>
        <input name="{{ $prefijo }}[descripcion]" value="{{ $dato('descripcion') }}"
               placeholder="{{ $placeholder ?? 'Descripción' }}" maxlength="500" @disabled($soloLectura)>
        @if($tipo !== 'mano_obra')
            @php($factorKey = $tipo === 'repuesto' && data_get($proforma->parametros_economicos_snapshot, 'factores_reventa.repuesto_valor_agregado') ? 'repuesto_valor_agregado' : $tipo)
            @php($factorReventa = data_get($proforma->parametros_economicos_snapshot, 'factores_reventa.'.$factorKey))
            <details class="pf-price-tools no-print">
                <summary>Costo y precio sugerido</summary>
                @if($tipo !== 'repuesto')
                    <label>Costo interno Bs.
                        <input class="pf-number" name="{{ $prefijo }}[costo_compra_unitario]" type="number" min="0" step="0.01" value="{{ $dato('costo_compra_unitario') }}" @disabled($soloLectura)>
                    </label>
                @endif
                <span>{{ $factorReventa ? 'Factor vigente al crear: '.$factorReventa : 'Factor sin configurar por Gerencia.' }}</span>
                @if($factorReventa && !$soloLectura)
                    <button type="button" class="pf-aplicar-sugerencia">Usar costo × factor</button>
                @endif
            </details>
        @endif
        @if($soloLectura && in_array($decision, ['aceptado', 'rechazado'], true))
            <span class="pf-row-decision pf-row-decision-{{ $decision }}">
                {{ $decision === 'aceptado' ? 'Aceptado por el cliente' : 'No autorizado por el cliente' }}
            </span>
        @endif
    </td>

    @if($tipo === 'mano_obra')
        <td><input class="pf-number pf-ut" name="{{ $prefijo }}[ut]" type="number" min="0" step="0.001" value="{{ $dato('ut') }}" @disabled($soloLectura)></td>
        <td><input name="{{ $prefijo }}[codigo_vw]" value="{{ $dato('codigo_vw') }}" @disabled($soloLectura)></td>
        <td><input name="{{ $prefijo }}[codigo_lkw]" value="{{ $dato('codigo_lkw') }}" @disabled($soloLectura)></td>
        <td class="pf-number pf-cut" data-value="{{ $costoPorUt }}">{{ number_format((float) $costoPorUt, 2, '.', '') }}</td>
        <td><output class="pf-number pf-total">0.00</output></td>
    @elseif($tipo === 'repuesto')
        <td><input class="pf-number pf-qty" name="{{ $prefijo }}[cantidad]" type="number" min="0" step="0.001" value="{{ $dato('cantidad', 1) }}" @disabled($soloLectura)></td>
        <td><input name="{{ $prefijo }}[unidad]" value="{{ $dato('unidad', 'pz') }}" @disabled($soloLectura)></td>
        <td><input name="{{ $prefijo }}[codigo_lkw]" value="{{ $dato('codigo_lkw') }}" @disabled($soloLectura)></td>
        <td><input class="pf-number pf-unit" name="{{ $prefijo }}[precio_unitario]" type="number" min="0" step="0.01" value="{{ $dato('precio_unitario') }}" @disabled($soloLectura)></td>
        <td><output class="pf-number pf-total">0.00</output></td>
        <td class="pf-internal"><select class="pf-state" name="{{ $prefijo }}[estado_compra]" @disabled($soloLectura)>
            @foreach(['pendiente' => 'Pendiente', 'cotizado' => 'Cotizado', 'comprar' => 'Comprar', 'comprado' => 'Comprado', 'no_aceptado' => 'No aceptado'] as $valor => $etiqueta)
                <option value="{{ $valor }}" @selected($dato('estado_compra', 'pendiente') === $valor)>{{ $etiqueta }}</option>
            @endforeach
        </select></td>
        <td class="pf-internal"><input class="pf-number pf-quote-hansa" name="{{ $prefijo }}[cotizacion_hansa]" type="number" min="0" step="0.01" value="{{ $dato('cotizacion_hansa') }}" @disabled($soloLectura)></td>
        <td class="pf-internal"><input class="pf-number pf-quote-covimor" name="{{ $prefijo }}[cotizacion_covimor]" type="number" min="0" step="0.01" value="{{ $dato('cotizacion_covimor') }}" @disabled($soloLectura)></td>
        <td class="pf-internal"><select class="pf-provider" name="{{ $prefijo }}[proveedor_elegido]" @disabled($soloLectura)>
            <option value="">Elegir</option>
            @foreach(['Hansa', 'Covimor', 'Otro'] as $proveedor)
                <option value="{{ $proveedor }}" @selected($dato('proveedor_elegido') === $proveedor)>{{ $proveedor }}</option>
            @endforeach
        </select></td>
        <td class="pf-internal"><input class="pf-number pf-cost-chosen" name="{{ $prefijo }}[costo_compra_unitario]" type="number" min="0" step="0.01" value="{{ $dato('costo_compra_unitario') }}" @disabled($soloLectura)></td>
    @else
        <td><input class="pf-number pf-qty" name="{{ $prefijo }}[cantidad]" type="number" min="0" step="0.001" value="{{ $dato('cantidad', 1) }}" @disabled($soloLectura)></td>
        <td><input name="{{ $prefijo }}[unidad]" value="{{ $dato('unidad', $tipo === 'lubricante' ? 'litro' : 'servicio') }}" @disabled($soloLectura)></td>
        <td><input name="{{ $prefijo }}[codigo_lkw]" value="{{ $dato('codigo_lkw') }}" @disabled($soloLectura)></td>
        <td><input class="pf-number pf-unit" name="{{ $prefijo }}[precio_unitario]" type="number" min="0" step="0.01" value="{{ $dato('precio_unitario') }}" @disabled($soloLectura)></td>
        <td><output class="pf-number pf-total">0.00</output></td>
    @endif

    <td class="no-print">
        @unless($soloLectura)
            <button type="button" class="pf-remove" title="Quitar fila" aria-label="Quitar fila">×</button>
        @endunless
    </td>
</tr>
@endif
