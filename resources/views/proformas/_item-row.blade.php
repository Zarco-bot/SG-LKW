@php
    $dato = fn (string $campo, mixed $predeterminado = '') => $item[$campo] ?? $predeterminado;
    $prefijo = "items[{$key}]";
    $decision = (string) $dato('decision_cliente', 'pendiente');
@endphp
<tr class="pf-calc-row {{ $decision === 'rechazado' ? 'pf-row-rejected' : '' }}"
    data-tipo="{{ $tipo }}" data-decision="{{ $decision }}">
    <td class="pf-row-number">
        <span class="pf-row-number-label">{{ $numero ?? 1 }}</span>
        <input type="hidden" name="{{ $prefijo }}[decision_cliente]" value="{{ $dato('decision_cliente', 'pendiente') }}" @disabled($soloLectura)>
    </td>
    <td>
        <input type="hidden" name="{{ $prefijo }}[tipo]" value="{{ $tipo }}" @disabled($soloLectura)>
        <input name="{{ $prefijo }}[descripcion]" value="{{ $dato('descripcion') }}"
               placeholder="{{ $placeholder ?? 'Descripción' }}" maxlength="500" @disabled($soloLectura)>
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
