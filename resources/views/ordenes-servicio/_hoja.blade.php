@php
    /**
     * Hoja de la Orden de Servicio, con sus dos caras.
     *
     * La usan show (lectura) y edit (relleno) con exactamente los mismos
     * nombres de campo, para que el contrato con el controlador no cambie.
     *
     * $orden               OrdenServicio
     * $inventarioDefinido  catálogo de inventario (config/orden_servicio.php)
     * $editable            bool
     * $ultimaAceptada      Proforma|null  · alimenta el reverso
     */
    $editable = $editable ?? false;
    $bloqueado = ! $editable;
    $inventarioDefinido = $inventarioDefinido ?? [];
    $ultimaAceptada = $ultimaAceptada ?? null;
    $inventario = collect(old('inventario_recepcion', $orden->inventario_recepcion ?? []));
    $val = fn (string $campo, mixed $porDefecto = '') => old($campo, data_get($orden, $campo, $porDefecto));
    $hora = fn (mixed $v) => $v ? substr((string) $v, 0, 5) : '';
    $texto = fn (mixed $v) => filled($v) ? $v : '—';

    // Regleta de combustible dibujada sobre el porcentaje que ya se guarda.
    $nivel = $orden->nivel_combustible !== null ? (float) $orden->nivel_combustible : null;
    $marcas = ['R' => 0, '1/4' => 25, '1/2' => 50, '3/4' => 75, 'F' => 100];
    $marcaActiva = null;
    if ($nivel !== null) {
        $marcaActiva = collect($marcas)
            ->sortBy(fn ($p) => abs($p - $nivel))
            ->keys()
            ->first();
    }

    // Reverso: la hoja de costos sale de la proforma aceptada, no se teclea aparte.
    $bloquesCosto = [
        'mano_obra' => 'MO · Servicios de mantenimiento',
        'servicio_tercero' => 'Servicio externo · electricidad / chapería / maquinado',
        'repuesto' => 'Repuestos (varios) / NK',
        'lubricante' => 'Lubricantes',
        'insumo_lavado' => 'Insumos y lavado',
        'traslado' => 'Gastos de traslado',
    ];
    $itemsCosto = $ultimaAceptada
        ? $ultimaAceptada->items->where('decision_cliente', 'aceptado')->groupBy('tipo')
        : collect();

    // Bloques del formulario impreso. El catálogo manda las claves y etiquetas;
    // la OS solo guarda las respuestas.
    $catalogos = $catalogos ?? config('orden_servicio');
    $inventarioFilas = $orden->inventarioParaMostrar();
    $resp = fn (string $categoria) => $orden->respuestasDe($categoria);
    $marcado = function (string $categoria, string $clave) use ($orden) {
        $r = $orden->respuestasDe($categoria)->get($clave);

        return $r ? $r->valor : null;
    };
    $correctivos = $orden->trabajosCorrectivos;
    $recomendados = $orden->serviciosRecomendados;
    $maxCorrectivos = (int) data_get($catalogos, 'max_trabajos_correctivos', 10);
    $maxRecomendados = (int) data_get($catalogos, 'max_servicios_recomendados', 3);

    // Estado físico: el diagrama es el mismo dibujo del formulario impreso y
    // las marcas se guardan en porcentaje, así que caen en el mismo punto en
    // cualquier pantalla y al imprimir.
    $tiposDano = (array) data_get($catalogos, 'tipos_dano', []);
    $maxMarcas = (int) data_get($catalogos, 'max_marcas_dano', 30);
    $marcasDano = collect(old('marcas_dano', $orden->marcasDano->map(fn ($m) => [
        'x' => $m->pos_x,
        'y' => $m->pos_y,
        'tipo' => $m->tipo,
        'observacion' => $m->observacion,
    ])->values()->all()))
        ->filter(fn ($m) => is_array($m) && data_get($m, 'x') !== null && data_get($m, 'y') !== null)
        ->map(fn ($m) => [
            'x' => round((float) data_get($m, 'x', 0), 2),
            'y' => round((float) data_get($m, 'y', 0), 2),
            'tipo' => array_key_exists((string) data_get($m, 'tipo'), $tiposDano)
                ? (string) data_get($m, 'tipo')
                : (string) array_key_first($tiposDano),
            'observacion' => (string) data_get($m, 'observacion', ''),
        ])
        ->values();
    $evidencias = $orden->evidencias;
    $maxEvidencias = (int) data_get($catalogos, 'evidencias.max_por_orden', 12);
    $mimesEvidencia = (array) data_get($catalogos, 'evidencias.mimes', ['jpg', 'jpeg', 'png', 'webp']);

    // El listado del visor se arma aquí, no dentro de @json: esa directiva
    // corta su argumento en el primer paréntesis de cierre y una expresión
    // repartida en varias líneas la deja partida por la mitad.
    $fotosVisor = $evidencias->values()->map(fn ($e) => [
        'original' => route('ordenes-servicio.evidencias.ver', [$orden, $e]),
        'miniatura' => route('ordenes-servicio.evidencias.miniatura', [$orden, $e]),
        'titulo' => $e->descripcion ?: $e->nombre_original,
        'peso' => $e->tamanoLegible(),
    ]);
@endphp

<article class="os-hoja" id="osHoja" data-cara="1">

    {{-- ===================================================== CARA 1 · ANVERSO --}}
    <div class="os-cara" data-cara="1">

        <header class="os-hoja-cab">
            <div class="os-logo">
                <img src="{{ asset('img/os/logo-lkw.png') }}" alt="LKW · Servicio autorizado Hansa">
                <span class="os-branch">{{ strtoupper($orden->sucursal->ciudad ?: $orden->sucursal->nombre) }}</span>
            </div>
            <div class="os-hoja-titulo">
                <h2>ORDEN DE SERVICIO</h2>
                <p>Camiones y Buses</p>
            </div>
            <div class="os-meta">
                <span class="e">N°</span><span class="v">{{ $orden->numero }}</span>
                <span class="e">Recepción</span>
                <span class="v">@if($editable)<input class="oc" type="date" name="fecha_recepcion" @required((int) $orden->etapa !== 1) value="{{ old('fecha_recepcion', $orden->fecha_recepcion?->format('Y-m-d')) }}">@else{{ $orden->fecha_recepcion?->format('d/m/Y') ?: 'Pendiente de ingreso' }}@endif</span>
                <span class="e l2">Hora</span>
                <span class="v l2">@if($editable)<input class="oc" type="time" name="hora_recepcion" value="{{ old('hora_recepcion', $hora($orden->hora_recepcion)) }}">@else{{ $hora($orden->hora_recepcion) ?: '—' }}@endif</span>
                <span class="e l2">Estado</span><span class="v l2">{{ $orden->estado_label }}</span>
            </div>
        </header>

        {{-- --------------------------------------------------- Datos del cliente --}}
        <div class="os-rej">
            <div class="os-rej-tit">Datos del cliente</div>
            <div class="os-g4">
                <label>Nombre</label>
                <span class="os-fijo">@if($editable)<input class="oc fijo" readonly name="cliente_nombre" value="{{ $val('cliente_nombre') }}">@else{{ $texto($orden->cliente_nombre) }}@endif</span>
                <label>Celular</label>
                <span>@if($editable)<input class="oc" name="cliente_celular" value="{{ $val('cliente_celular') }}" maxlength="80">@else{{ $texto($orden->cliente_celular) }}@endif</span>

                <label>Empresa</label>
                <span class="os-fijo">@if($editable)<input class="oc fijo" readonly name="cliente_empresa" value="{{ $val('cliente_empresa') }}">@else{{ $texto($orden->cliente_empresa) }}@endif</span>
                <label>NIT</label>
                <span class="os-fijo">@if($editable)<input class="oc fijo" readonly name="cliente_nit" value="{{ $val('cliente_nit') }}">@else{{ $texto($orden->cliente_nit) }}@endif</span>

                <label>Código cliente</label>
                <span>@if($editable)<input class="oc" name="codigo_cliente" value="{{ $val('codigo_cliente') }}" maxlength="80">@else{{ $texto($orden->codigo_cliente) }}@endif</span>
                <label>Teléfono(s)</label>
                <span>@if($editable)<input class="oc" name="cliente_telefono" value="{{ $val('cliente_telefono') }}" maxlength="80">@else{{ $texto($orden->cliente_telefono) }}@endif</span>

                <label>Dirección</label>
                <span>@if($editable)<input class="oc" name="cliente_direccion" value="{{ $val('cliente_direccion') }}" maxlength="255">@else{{ $texto($orden->cliente_direccion) }}@endif</span>
                <label>Contacto</label>
                <span>@if($editable)<input class="oc" name="cliente_contacto" value="{{ $val('cliente_contacto') }}" maxlength="180">@else{{ $texto($orden->cliente_contacto) }}@endif</span>

                <label>N.º pedido</label>
                <span>@if($editable)<input class="oc" name="numero_orden_cliente" value="{{ $val('numero_orden_cliente') }}" maxlength="80">@else{{ $texto($orden->numero_orden_cliente) }}@endif</span>
                <label>N.º factura</label>
                <span class="os-fijo">{{ $texto($orden->numero_factura) }}</span>
            </div>
        </div>

        {{-- --------------------------------------- Vehículo, implemento e inventario --}}
        <div class="os-dos-caras">
            <div>
                <div class="os-rej">
                    <div class="os-rej-tit">Características del vehículo</div>
                    <div class="os-g4">
                        <label>Marca</label><span class="os-fijo">@if($editable)<input class="oc fijo" readonly name="vehiculo_marca_serie" value="{{ $val('vehiculo_marca_serie') }}">@else{{ $texto($orden->vehiculo_marca_serie) }}@endif</span>
                        <label>Modelo</label><span class="os-fijo">@if($editable)<input class="oc fijo" readonly name="vehiculo_modelo" value="{{ $val('vehiculo_modelo') }}">@else{{ $texto($orden->vehiculo_modelo) }}@endif</span>
                        <label>Año</label><span class="os-fijo">@if($editable)<input class="oc fijo" readonly name="vehiculo_anio" value="{{ $val('vehiculo_anio') }}">@else{{ $texto($orden->vehiculo_anio) }}@endif</span>
                        <label>Color</label><span class="os-fijo">@if($editable)<input class="oc fijo" readonly name="vehiculo_color" value="{{ $val('vehiculo_color') }}">@else{{ $texto($orden->vehiculo_color) }}@endif</span>
                        <label>N.º motor</label><span class="os-fijo">@if($editable)<input class="oc fijo" readonly name="vehiculo_motor" value="{{ $val('vehiculo_motor') }}">@else{{ $texto($orden->vehiculo_motor) }}@endif</span>
                        <label>N.º chasis</label><span class="os-fijo">@if($editable)<input class="oc fijo" readonly name="vehiculo_chasis" value="{{ $val('vehiculo_chasis') }}">@else{{ $texto($orden->vehiculo_chasis) }}@endif</span>
                        <label>Cil. (cc)</label>
                        <span>@if($editable)<input class="oc n" type="number" min="0" name="vehiculo_cilindrada_cc" value="{{ $val('vehiculo_cilindrada_cc') }}">@else{{ $orden->vehiculo_cilindrada_cc ? $orden->vehiculo_cilindrada_cc.' cc' : '—' }}@endif</span>
                        <label>Placa</label><span class="os-fijo">@if($editable)<input class="oc fijo" readonly name="vehiculo_placa" value="{{ $val('vehiculo_placa') }}">@else{{ $texto($orden->vehiculo_placa) }}@endif</span>
                        <label>N.º empresa</label>
                        <span>@if($editable)<input class="oc" name="vehiculo_numero_empresa" value="{{ $val('vehiculo_numero_empresa') }}" maxlength="80">@else{{ $texto($orden->vehiculo_numero_empresa) }}@endif</span>
                        <label>Procedencia</label>
                        <span>@if($editable)<input class="oc" name="vehiculo_procedencia" value="{{ $val('vehiculo_procedencia') }}" maxlength="120">@else{{ $texto($orden->vehiculo_procedencia) }}@endif</span>
                        <label>Hrs.</label>
                        <span>@if($editable)<input class="oc n" type="number" min="0" step="0.01" name="vehiculo_horas" value="{{ $val('vehiculo_horas') }}">@else{{ $texto($orden->vehiculo_horas) }}@endif</span>
                        <label>Km.</label>
                        <span>@if($editable)<input class="oc n" type="number" min="0" name="vehiculo_kilometraje" value="{{ $val('vehiculo_kilometraje') }}">@else{{ $orden->vehiculo_kilometraje ? number_format($orden->vehiculo_kilometraje, 0, ',', '.') : '—' }}@endif</span>
                    </div>
                </div>

                <div class="os-rej">
                    <div class="os-rej-tit">Características del implemento</div>
                    <div class="os-g4">
                        <label>Descripción</label><span class="os-fijo">@if($editable)<input class="oc fijo" readonly name="implemento_descripcion" value="{{ $val('implemento_descripcion') }}">@else{{ $texto($orden->implemento_descripcion) }}@endif</span>
                        <label>Marca</label><span class="os-fijo">@if($editable)<input class="oc fijo" readonly name="implemento_marca" value="{{ $val('implemento_marca') }}">@else{{ $texto($orden->implemento_marca) }}@endif</span>
                        <label>Modelo</label><span class="os-fijo">@if($editable)<input class="oc fijo" readonly name="implemento_modelo" value="{{ $val('implemento_modelo') }}">@else{{ $texto($orden->implemento_modelo) }}@endif</span>
                        <label>Año</label><span class="os-fijo">@if($editable)<input class="oc fijo" readonly name="implemento_anio" value="{{ $val('implemento_anio') }}">@else{{ $texto($orden->implemento_anio) }}@endif</span>
                        <label>Color</label>
                        <span>@if($editable)<input class="oc" name="implemento_color" value="{{ $val('implemento_color') }}" maxlength="80">@else{{ $texto($orden->implemento_color) }}@endif</span>
                        <label>N.º chasis</label>
                        <span>@if($editable)<input class="oc" name="implemento_chasis" value="{{ $val('implemento_chasis') }}" maxlength="80">@else{{ $texto($orden->implemento_chasis) }}@endif</span>
                        <label>N.º empresa</label>
                        <span>@if($editable)<input class="oc" name="implemento_numero_empresa" value="{{ $val('implemento_numero_empresa') }}" maxlength="80">@else{{ $texto($orden->implemento_numero_empresa) }}@endif</span>
                        <label>Procedencia</label>
                        <span>@if($editable)<input class="oc" name="implemento_procedencia" value="{{ $val('implemento_procedencia') }}" maxlength="120">@else{{ $texto($orden->implemento_procedencia) }}@endif</span>
                    </div>
                </div>

                {{-- ------------------------------------ Estado físico del vehículo --}}
                <div class="os-rej os-fisico">
                    <div class="os-rej-tit">Estado físico del vehículo</div>

                    <div class="os-diagrama" id="osDiagrama"
                         @if($editable) data-editable="1" data-max="{{ $maxMarcas }}" @endif>
                        <img class="os-diagrama-img" id="osDiagramaImg"
                             src="{{ asset(data_get($catalogos, 'diagrama_vehiculo', 'img/os/camion-vistas.png')) }}"
                             alt="Vistas del vehículo: lateral izquierdo, frontal, posterior y lateral derecho"
                             @if($editable) title="Clic sobre el punto dañado" @endif>
                        <div class="os-pines" id="osPines" aria-hidden="true">
                            @unless($editable)
                                @foreach($orden->marcasDano as $i => $m)
                                    <span class="os-pin" style="left:{{ $m->pos_x }}%;top:{{ $m->pos_y }}%">{{ $i + 1 }}</span>
                                @endforeach
                            @endunless
                        </div>
                    </div>

                    @if($editable)
                        <script type="application/json" id="osTiposDano">@json($tiposDano)</script>
                        <script type="application/json" id="osMarcasSemilla">@json($marcasDano)</script>
                        <table class="os-tabla-marcas">
                            <thead>
                                <tr>
                                    <th class="n">N°</th>
                                    <th>Vista</th>
                                    <th>Tipo</th>
                                    <th>Detalle</th>
                                    <th class="q"><span class="oculto-sr">Quitar</span></th>
                                </tr>
                            </thead>
                            <tbody id="osMarcasCuerpo"></tbody>
                        </table>
                        <p class="os-vacio" id="osMarcasVacio">Sin marcas registradas.</p>
                    @else
                        @if($orden->marcasDano->isNotEmpty())
                            <table class="os-tabla-marcas">
                                <thead>
                                    <tr><th class="n">N°</th><th>Vista</th><th>Tipo</th><th>Detalle</th></tr>
                                </thead>
                                <tbody>
                                    @foreach($orden->marcasDano as $i => $m)
                                        <tr>
                                            <td class="n">{{ $i + 1 }}</td>
                                            <td>{{ $m->vistaEtiqueta() }}</td>
                                            <td>{{ $m->tipo_etiqueta }}</td>
                                            <td>{{ $m->observacion ?: '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @else
                            <p class="os-vacio">Sin marcas registradas.</p>
                        @endif
                    @endif

                    <div class="os-rej-tit sub">Fotografías</div>
                    @if($evidencias->isNotEmpty())
                        <div class="os-evid">
                            @foreach($evidencias as $indice => $ev)
                                <figure class="os-evid-item">
                                    {{-- La rejilla pide la miniatura. El clic abre el visor de la
                                         página; el href queda como respaldo si no hay JavaScript. --}}
                                    <a class="os-evid-abrir" data-ver-foto="{{ $indice }}"
                                       target="_blank" rel="noopener"
                                       href="{{ route('ordenes-servicio.evidencias.ver', [$orden, $ev]) }}"
                                       title="Ver la fotografía completa">
                                        <img src="{{ route('ordenes-servicio.evidencias.miniatura', [$orden, $ev]) }}"
                                             alt="{{ $ev->descripcion ?: $ev->nombre_original }}" loading="lazy">
                                    </a>
                                    <figcaption>
                                        @if($editable)
                                            <input class="oc" name="evidencias_existentes[{{ $ev->id }}][descripcion]"
                                                   value="{{ old('evidencias_existentes.'.$ev->id.'.descripcion', $ev->descripcion) }}"
                                                   maxlength="200" placeholder="{{ $ev->nombre_original }}">
                                            <label class="os-evid-quitar">
                                                <input type="checkbox" value="1"
                                                       name="evidencias_existentes[{{ $ev->id }}][eliminar]">
                                                <span>Quitar</span>
                                            </label>
                                        @else
                                            <span class="os-evid-txt">{{ $ev->descripcion ?: $ev->nombre_original }}</span>
                                            <span class="os-evid-peso">{{ $ev->tamanoLegible() }}</span>
                                        @endif
                                    </figcaption>
                                </figure>
                            @endforeach
                        </div>
                    @elseif(! $editable)
                        <p class="os-vacio">Sin fotografías.</p>
                    @endif

                    @if(($editable && $evidencias->count() < $maxEvidencias) || $evidencias->isNotEmpty())
                        <div class="os-evid-alta no-print">
                            @if($editable && $evidencias->count() < $maxEvidencias)
                                <label class="os-evid-boton" for="osEvidInput">Añadir fotografías</label>
                                <input type="file" id="osEvidInput" name="evidencias[]" multiple
                                       class="oculto-sr"
                                       accept="{{ collect($mimesEvidencia)->map(fn ($m) => 'image/'.($m === 'jpg' ? 'jpeg' : $m))->unique()->implode(',') }}">
                                <span class="os-evid-elegidas" id="osEvidElegidas"></span>
                            @endif
                            @if($evidencias->isNotEmpty())
                                {{-- type="button": dentro del formulario, sin esto enviaría la OS. --}}
                                <button type="button" class="os-evid-boton" id="osEvidVer">
                                    Ver fotografías ({{ $evidencias->count() }})
                                </button>
                            @endif
                        </div>
                    @endif

                    @if($evidencias->isNotEmpty())
                        <script type="application/json" id="osEvidLista">@json($fotosVisor)</script>

                        {{-- Visor en la propia página. Fuera de la hoja impresa. --}}
                        <div class="os-visor no-print" id="osVisor" hidden
                             role="dialog" aria-modal="true" aria-label="Fotografías del vehículo">
                            <div class="os-visor-fondo" data-cerrar-visor></div>
                            <div class="os-visor-caja">
                                <div class="os-visor-barra">
                                    <span class="os-visor-tit" id="osVisorTitulo"></span>
                                    <span class="os-visor-pos" id="osVisorPos"></span>
                                    <a class="os-visor-btn" id="osVisorAbrir" target="_blank" rel="noopener" href="#">
                                        Abrir aparte
                                    </a>
                                    <button type="button" class="os-visor-btn" id="osVisorCerrar"
                                            data-cerrar-visor aria-label="Cerrar el visor">Cerrar</button>
                                </div>
                                <div class="os-visor-lienzo">
                                    <button type="button" class="os-visor-paso" data-paso="-1"
                                            aria-label="Fotografía anterior">&lsaquo;</button>
                                    <img id="osVisorImg" src="" alt="">
                                    <button type="button" class="os-visor-paso" data-paso="1"
                                            aria-label="Fotografía siguiente">&rsaquo;</button>
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            <div class="os-rej">
                <div class="os-rej-tit">Inventario de equipo</div>
                <div class="os-inv">
                    {{-- Las OS anteriores guardan el inventario en JSON y las nuevas
                         de forma relacional; el modelo devuelve una sola lista. --}}
                    @foreach($inventarioFilas as $fila)
                        <label class="os-inv-item {{ $fila['heredado'] ? 'heredado' : '' }}">
                            @if($editable)
                                <input type="checkbox" name="checklist[inventario][{{ $fila['clave'] }}]" value="si"
                                       @checked($fila['presente'])>
                                <input type="hidden" name="inventario_recepcion[{{ $fila['clave'] }}]"
                                       value="{{ $fila['presente'] ? 1 : 0 }}">
                            @else
                                <span class="os-casilla {{ $fila['presente'] ? 'si' : '' }}" aria-hidden="true"></span>
                                <span class="oculto-sr">{{ $fila['presente'] ? 'Sí' : 'No' }}</span>
                            @endif
                            <span>{{ $fila['etiqueta'] }}</span>
                        </label>
                    @endforeach
                </div>
                <div class="os-rej-tit sub">Observaciones</div>
                <div class="os-obs">
                    @if($editable)
                        <textarea class="oc" name="observaciones_recepcion" rows="3">{{ $val('observaciones_recepcion') }}</textarea>
                    @else
                        {{ $orden->observaciones_recepcion ?: 'Sin observaciones.' }}
                    @endif
                </div>
                <div class="os-recep-pie">
                    <div>
                        <span class="os-mini">N.º llaves de encendido recibidas</span>
                        @if($editable)
                            <input class="oc n corto" type="number" min="0" max="20" name="cantidad_llaves" value="{{ $val('cantidad_llaves', 1) }}" required>
                        @else
                            <b>{{ $orden->cantidad_llaves }}</b>
                        @endif
                    </div>
                    <div>
                        <span class="os-mini">Combustible</span>
                        <div class="os-regleta" role="img"
                             aria-label="Nivel de combustible {{ $nivel !== null ? $nivel.'%' : 'sin registrar' }}">
                            @foreach($marcas as $etiqueta => $porcentaje)
                                <span class="{{ $marcaActiva === $etiqueta ? 'activo' : '' }}">{{ $etiqueta }}</span>
                            @endforeach
                        </div>
                        @if($editable)
                            <input class="oc n corto" type="number" min="0" max="100" step="1"
                                   name="nivel_combustible" value="{{ $val('nivel_combustible') }}"
                                   aria-label="Nivel de combustible en porcentaje">
                            <span class="os-mini">%</span>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        {{-- ------------------------------------- Bloques del formulario impreso --}}
        <div class="os-dos-caras">
            <div class="os-rej">
                <div class="os-rej-tit">Servicio de mantenimiento preventivo</div>
                <div class="os-casillas">
                    @foreach(data_get($catalogos, 'servicios_preventivos', []) as $clave => $etiqueta)
                        <label class="os-inv-item">
                            @if($editable)
                                <input type="checkbox" name="checklist[preventivo][{{ $clave }}]" value="si"
                                       @checked($marcado('preventivo', $clave) === 'si')>
                            @else
                                <span class="os-casilla {{ $marcado('preventivo', $clave) === 'si' ? 'si' : '' }}" aria-hidden="true"></span>
                            @endif
                            <span>{{ $etiqueta }}</span>
                        </label>
                    @endforeach
                </div>

                <div class="os-rej-tit sub">Servicio de lubricación</div>
                <table class="os-tabla-lub">
                    <thead>
                        <tr>
                            <th>Conjunto</th>
                            @foreach(data_get($catalogos, 'servicio_lubricacion_valores', []) as $etiqueta)
                                <th>{{ $etiqueta }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach(data_get($catalogos, 'servicio_lubricacion', []) as $clave => $etiqueta)
                            <tr>
                                <td>{{ $etiqueta }}</td>
                                @foreach(array_keys((array) data_get($catalogos, 'servicio_lubricacion_valores', [])) as $valor)
                                    <td class="c">
                                        @if($editable)
                                            <input type="radio" name="checklist[lubricacion][{{ $clave }}]"
                                                   value="{{ $valor }}" @checked($marcado('lubricacion', $clave) === $valor)
                                                   aria-label="{{ $etiqueta }} · {{ $valor }}">
                                        @else
                                            <span class="os-casilla {{ $marcado('lubricacion', $clave) === $valor ? 'si' : '' }}" aria-hidden="true"></span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="os-rej">
                <div class="os-rej-tit">Servicio de mantenimiento correctivo a realizar</div>
                <ol class="os-lista-correctivos">
                    @for($i = 0; $i < $maxCorrectivos; $i++)
                        @php $fila = $correctivos->get($i); @endphp
                        @if($editable || $fila)
                            <li>
                                @if($editable)
                                    <input class="oc" name="trabajos_correctivos[{{ $i }}]" maxlength="500"
                                           value="{{ old('trabajos_correctivos.'.$i, $fila?->descripcion) }}"
                                           aria-label="Trabajo correctivo {{ $i + 1 }}">
                                @else
                                    {{ $fila?->descripcion }}
                                @endif
                            </li>
                        @endif
                    @endfor
                </ol>
                @if(! $editable && $correctivos->isEmpty())
                    <p class="os-sin-datos">Sin trabajos correctivos registrados.</p>
                @endif

                <div class="os-rej-tit sub">Lavado</div>
                <div class="os-lavado">
                    <div>
                        <span class="os-mini">Para el mantenimiento</span>
                        <div class="os-casillas">
                            @foreach(data_get($catalogos, 'lavado_mantenimiento', []) as $clave => $etiqueta)
                                <label class="os-inv-item">
                                    @if($editable)
                                        <input type="checkbox" name="checklist[lavado_mantenimiento][{{ $clave }}]" value="si"
                                               @checked($marcado('lavado_mantenimiento', $clave) === 'si')>
                                    @else
                                        <span class="os-casilla {{ $marcado('lavado_mantenimiento', $clave) === 'si' ? 'si' : '' }}" aria-hidden="true"></span>
                                    @endif
                                    <span>{{ $etiqueta }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                    <div>
                        <span class="os-mini">Para entrega al cliente</span>
                        <div class="os-casillas">
                            @foreach(data_get($catalogos, 'lavado_entrega', []) as $clave => $etiqueta)
                                <label class="os-inv-item">
                                    @if($editable)
                                        <input type="checkbox" name="checklist[lavado_entrega][{{ $clave }}]" value="si"
                                               @checked($marcado('lavado_entrega', $clave) === 'si')>
                                    @else
                                        <span class="os-casilla {{ $marcado('lavado_entrega', $clave) === 'si' ? 'si' : '' }}" aria-hidden="true"></span>
                                    @endif
                                    <span>{{ $etiqueta }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="os-rej">
            <div class="os-rej-tit">Servicios recomendados por el taller</div>
            <table class="os-tabla-recomendados">
                <thead>
                    <tr><th class="nn">N.º</th><th>Servicio sugerido</th><th class="km">Km</th><th class="km">Horas</th></tr>
                </thead>
                <tbody>
                    @for($i = 0; $i < $maxRecomendados; $i++)
                        @php $fila = $recomendados->get($i); @endphp
                        @if($editable || $fila)
                            <tr>
                                <td class="nn">{{ $i + 1 }}</td>
                                <td>
                                    @if($editable)
                                        <input class="oc" name="servicios_recomendados[{{ $i }}][descripcion]" maxlength="500"
                                               value="{{ old('servicios_recomendados.'.$i.'.descripcion', $fila?->descripcion) }}"
                                               aria-label="Servicio recomendado {{ $i + 1 }}">
                                    @else
                                        {{ $fila?->descripcion }}
                                    @endif
                                </td>
                                <td class="km">
                                    @if($editable)
                                        <input class="oc n" type="number" min="0" name="servicios_recomendados[{{ $i }}][kilometraje]"
                                               value="{{ old('servicios_recomendados.'.$i.'.kilometraje', $fila?->kilometraje) }}"
                                               aria-label="Kilometraje sugerido {{ $i + 1 }}">
                                    @else
                                        {{ $fila?->kilometraje ? number_format($fila->kilometraje, 0, ',', '.') : '' }}
                                    @endif
                                </td>
                                <td class="km">
                                    @if($editable)
                                        <input class="oc n" type="number" min="0" step="0.01" name="servicios_recomendados[{{ $i }}][horas]"
                                               value="{{ old('servicios_recomendados.'.$i.'.horas', $fila?->horas) }}"
                                               aria-label="Horas sugeridas {{ $i + 1 }}">
                                    @else
                                        {{ $fila?->horas }}
                                    @endif
                                </td>
                            </tr>
                        @endif
                    @endfor
                </tbody>
            </table>
            @if(! $editable && $recomendados->isEmpty())
                <p class="os-sin-datos">Sin servicios recomendados registrados.</p>
            @endif
        </div>

        {{-- --------------------------------------------------- Trabajo y entrega --}}
        <div class="os-rej">
            <div class="os-rej-tit">Informe técnico del servicio</div>
            <div class="os-g2-texto">
                @foreach(['antecedentes_servicio' => 'Antecedentes', 'acciones_realizadas' => 'Acciones realizadas', 'conclusiones_servicio' => 'Conclusiones', 'repuestos_utilizados' => 'Repuestos usados o entregados'] as $campoInforme => $etiquetaInforme)
                    <div>
                        <span class="os-mini">{{ $etiquetaInforme }}</span>
                        @if($editable)
                            <textarea class="oc" name="{{ $campoInforme }}" rows="3" maxlength="10000">{{ $val($campoInforme) }}</textarea>
                            @error($campoInforme)<small class="error">{{ $message }}</small>@enderror
                        @else
                            <p>{{ $orden->{$campoInforme} ?: 'Pendiente de registrar.' }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
            <div class="os-g2-texto">
                <div>
                    <span class="os-mini">Diagnóstico / resumen final</span>
                    @if($editable)
                        <textarea class="oc" name="diagnostico_actual" rows="4">{{ $val('diagnostico_actual') }}</textarea>
                    @else
                        <p>{{ $orden->diagnostico_actual ?: 'Pendiente de registrar.' }}</p>
                    @endif
                </div>
                <div>
                    <span class="os-mini">Recomendaciones</span>
                    @if($editable)
                        <textarea class="oc" name="recomendaciones" rows="4">{{ $val('recomendaciones') }}</textarea>
                    @else
                        <p>{{ $orden->recomendaciones ?: 'Sin recomendaciones registradas.' }}</p>
                    @endif
                </div>
            </div>
        </div>

        <div class="os-rej">
            <div class="os-rej-tit">Entrega</div>
            <div class="os-g4">
                <label>Entrega estimada</label>
                <span>@if($editable)<input class="oc" type="date" name="fecha_estimada_entrega" value="{{ old('fecha_estimada_entrega', $orden->fecha_estimada_entrega?->format('Y-m-d')) }}">@else{{ $orden->fecha_estimada_entrega?->format('d/m/Y') ?: 'Por definir' }}@endif</span>
                <label>Hora</label>
                <span>@if($editable)<input class="oc" type="time" name="hora_estimada_entrega" value="{{ old('hora_estimada_entrega', $hora($orden->hora_estimada_entrega)) }}">@else{{ $hora($orden->hora_estimada_entrega) ?: '—' }}@endif</span>

                <label>Entrega real</label>
                <span>@if($editable)<input class="oc" type="date" name="fecha_entrega_real" value="{{ old('fecha_entrega_real', $orden->fecha_entrega_real?->format('Y-m-d')) }}">@else{{ $orden->fecha_entrega_real?->format('d/m/Y') ?: '—' }}@endif</span>
                <label>Hora</label>
                <span>@if($editable)<input class="oc" type="time" name="hora_entrega_real" value="{{ old('hora_entrega_real', $hora($orden->hora_entrega_real)) }}">@else{{ $hora($orden->hora_entrega_real) ?: '—' }}@endif</span>

                <label>Km. de salida</label>
                <span>@if($editable)<input class="oc n" type="number" min="0" name="vehiculo_kilometraje_salida" value="{{ $val('vehiculo_kilometraje_salida') }}">@else{{ $texto($orden->vehiculo_kilometraje_salida) }}@endif</span>
                <label>Hrs. de salida</label>
                <span>@if($editable)<input class="oc n" type="number" min="0" step="0.01" name="vehiculo_horas_salida" value="{{ $val('vehiculo_horas_salida') }}">@else{{ $texto($orden->vehiculo_horas_salida) }}@endif</span>
            </div>
        </div>

        <div class="os-firmas">
            <div>
                <span class="os-mini">Técnico asignado</span>
                @if($editable)
                    <input class="oc" name="tecnico_asignado" value="{{ $val('tecnico_asignado') }}" maxlength="180">
                @else
                    <b>{{ $texto($orden->tecnico_asignado) }}</b>
                @endif
            </div>
            <div>
                <span class="os-mini">Jefe de taller</span>
                @if($editable)
                    <input class="oc" name="jefe_taller_responsable" value="{{ $val('jefe_taller_responsable') }}" maxlength="180">
                @else
                    <b>{{ $texto($orden->jefe_taller_responsable) }}</b>
                @endif
            </div>
            <div>
                <span class="os-mini">Cliente</span>
                @if($editable)
                    <label class="os-conforme">
                        <input type="checkbox" name="conformidad_cliente" value="1" @checked((bool) $val('conformidad_cliente', false))>
                        <span>Conformidad registrada</span>
                    </label>
                @else
                    <b>{{ $orden->conformidad_cliente ? 'Conformidad registrada' : 'Pendiente' }}</b>
                    @if($orden->conformidad_cliente_at)
                        <small>{{ $orden->conformidad_cliente_at->format('d/m/Y H:i') }}</small>
                    @endif
                @endif
            </div>
        </div>

        @if($editable)
            {{-- Campos de gestión que no figuran en el papel pero que la OS necesita. --}}
            <div class="os-rej os-solo-edicion no-print">
                <div class="os-rej-tit">Datos de gestión interna</div>
                <div class="os-g4">
                    <label>Referencia interna</label>
                    <span><input class="oc" name="nombre" value="{{ $val('nombre') }}" maxlength="180"></span>
                    <label>Forma de contacto</label>
                    <span>
                        <select class="oc" name="forma_contacto_cliente">
                            <option value="">Por definir</option>
                            @foreach(($formasContacto ?? []) as $clave => $etiqueta)
                                <option value="{{ $clave }}" @selected($val('forma_contacto_cliente') === $clave)>{{ $etiqueta }}</option>
                            @endforeach
                        </select>
                    </span>

                    <label>Ingreso coordinado</label>
                    <span><input class="oc" type="date" name="fecha_ingreso_coordinada" value="{{ old('fecha_ingreso_coordinada', $orden->fecha_ingreso_coordinada?->format('Y-m-d')) }}"></span>
                    <label>Hora coordinada</label>
                    <span><input class="oc" type="time" name="hora_ingreso_coordinada" value="{{ old('hora_ingreso_coordinada', $hora($orden->hora_ingreso_coordinada)) }}"></span>

                    <label>Correo del cliente</label>
                    <span><input class="oc" type="email" name="cliente_email" value="{{ $val('cliente_email') }}" maxlength="180"></span>
                    <label>Costo total interno</label>
                    <span><input class="oc n" type="number" min="0.01" step="0.01" name="costo_total_interno" value="{{ $val('costo_total_interno') }}"></span>
                </div>
            </div>
        @endif

        <p class="os-legal">
            El Cliente autoriza realizar las pruebas necesarias de verificación. Cualquier reclamo u observación
            por el servicio debe hacerse conocer dentro de las 24 horas siguientes a la entrega.
        </p>
    </div>

    {{-- ===================================================== CARA 2 · REVERSO --}}
    <div class="os-cara" data-cara="2" hidden>
        <header class="os-hoja-cab reverso">
            <div class="os-hoja-titulo">
                <h2>HOJA DE COSTOS POR SERVICIO</h2>
                <p>{{ $orden->numero }} · uso interno</p>
            </div>
        </header>

        @if(! $ultimaAceptada)
            <p class="os-vacio-hoja">
                El reverso se completa con la proforma aceptada. Todavía no hay ninguna.
            </p>
        @else
            <p class="os-fuente">Según <b>{{ $ultimaAceptada->numero }}</b></p>

            @php $totalGeneral = 0; $costoGeneral = 0; @endphp
            @foreach($bloquesCosto as $tipo => $titulo)
                @php
                    $filas = $itemsCosto->get($tipo, collect());
                    $subtotal = (float) $filas->sum(fn ($i) => (float) $i->total);
                    $subcosto = (float) $filas->sum(fn ($i) => (float) $i->costo_compra_unitario * (float) ($i->cantidad ?: 1));
                    $totalGeneral += $subtotal;
                    $costoGeneral += $subcosto;
                @endphp
                <table class="os-tabla-costo">
                    <thead>
                        <tr><th colspan="7">{{ $titulo }}</th></tr>
                        <tr>
                            <th class="nn">N.º</th>
                            <th>Descripción</th>
                            <th class="cod">Código</th>
                            <th class="ct">{{ $tipo === 'mano_obra' ? 'UT' : 'Cant.' }}</th>
                            <th class="mo">Precio U.</th>
                            <th class="mo">Costo U.</th>
                            <th class="mo">Total Bs</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($filas as $i => $item)
                            <tr>
                                <td class="nn">{{ $i + 1 }}</td>
                                <td>{{ $item->descripcion }}</td>
                                <td class="cod">{{ $item->codigo_lkw ?: ($item->codigo_vw ?: '—') }}</td>
                                <td class="ct">{{ $tipo === 'mano_obra' ? $item->ut : $item->cantidad }}</td>
                                <td class="mo">{{ number_format((float) $item->precio_unitario, 2, ',', '.') }}</td>
                                <td class="mo">{{ $item->costo_compra_unitario ? number_format((float) $item->costo_compra_unitario, 2, ',', '.') : '—' }}</td>
                                <td class="mo">{{ number_format((float) $item->total, 2, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="os-sin-filas">Sin registros aceptados en este bloque.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="5">Subtotal</td>
                            <td class="mo">{{ $subcosto > 0 ? number_format($subcosto, 2, ',', '.') : '—' }}</td>
                            <td class="mo">{{ number_format($subtotal, 2, ',', '.') }}</td>
                        </tr>
                    </tfoot>
                </table>
            @endforeach

            <div class="os-total-costo">
                <span>Total aceptado del servicio</span>
                <b>Bs. {{ number_format($totalGeneral, 2, ',', '.') }}</b>
            </div>
            <div class="os-total-costo interno">
                <span>Costo conocido de repuestos e insumos</span>
                <b>Bs. {{ number_format($costoGeneral, 2, ',', '.') }}</b>
            </div>
            <div class="os-total-costo interno">
                <span>Costo total interno registrado en la OS</span>
                <b>{{ $orden->costo_total_interno ? 'Bs. '.number_format((float) $orden->costo_total_interno, 2, ',', '.') : 'Sin registrar' }}</b>
            </div>

        @endif
    </div>

    {{-- ===================================================== CONMUTADOR DE CARA --}}
    <div class="os-caras-nav no-print" role="group" aria-label="Cara de la Orden de Servicio">
        <button type="button" class="os-cara-btn activo" data-ir-cara="1" aria-pressed="true">
            <b>1</b><span>Anverso</span>
        </button>
        <button type="button" class="os-cara-btn" data-ir-cara="2" aria-pressed="false">
            <b>2</b><span>Costos</span>
        </button>
    </div>
</article>

@once
    @push('scripts')
    <script>
    (function () {
        const hoja = document.getElementById('osHoja');
        if (!hoja) return;
        hoja.addEventListener('click', function (evento) {
            const boton = evento.target.closest('[data-ir-cara]');
            if (!boton) return;
            const cara = boton.dataset.irCara;
            hoja.dataset.cara = cara;
            hoja.querySelectorAll('.os-cara').forEach(function (lado) {
                lado.hidden = lado.dataset.cara !== cara;
            });
            hoja.querySelectorAll('.os-cara-btn').forEach(function (b) {
                const activo = b.dataset.irCara === cara;
                b.classList.toggle('activo', activo);
                b.setAttribute('aria-pressed', activo ? 'true' : 'false');
            });
        });
    })();

    // -------------------------------------- Marcas sobre el diagrama del vehículo
    (function () {
        const caja = document.getElementById('osDiagrama');
        if (!caja || caja.dataset.editable !== '1') return;

        const imagen = document.getElementById('osDiagramaImg');
        const pines = document.getElementById('osPines');
        const cuerpo = document.getElementById('osMarcasCuerpo');
        const vacio = document.getElementById('osMarcasVacio');
        const maximo = parseInt(caja.dataset.max, 10) || 30;
        const tipos = JSON.parse(document.getElementById('osTiposDano').textContent || '{}');
        const clavesTipo = Object.keys(tipos);
        let marcas = JSON.parse(document.getElementById('osMarcasSemilla').textContent || '[]');

        // Mismos cuadrantes que config/orden_servicio.php. Solo sirve para
        // mostrar la vista en la tabla: el servidor la vuelve a deducir.
        const cuadrantes = [
            ['lateral_izq', 'Lateral izquierdo', 62, 48],
            ['frontal', 'Frontal', 100, 48],
            ['posterior', 'Posterior', 38, 100],
            ['lateral_der', 'Lateral derecho', 100, 100],
        ];
        function vistaDe(x, y) {
            for (const [, etiqueta, hastaX, hastaY] of cuadrantes) {
                if (x <= hastaX && y <= hastaY) return etiqueta;
            }
            return cuadrantes[0][1];
        }

        function escapar(texto) {
            const d = document.createElement('div');
            d.textContent = texto == null ? '' : texto;
            return d.innerHTML;
        }

        function pintar() {
            pines.innerHTML = marcas.map(function (m, i) {
                return '<span class="os-pin" style="left:' + m.x + '%;top:' + m.y + '%">' + (i + 1) + '</span>';
            }).join('');

            cuerpo.innerHTML = marcas.map(function (m, i) {
                const opciones = clavesTipo.map(function (clave) {
                    return '<option value="' + clave + '"' + (clave === m.tipo ? ' selected' : '') + '>'
                        + escapar(tipos[clave]) + '</option>';
                }).join('');
                return '<tr>'
                    + '<td class="n">' + (i + 1) + '</td>'
                    + '<td>' + escapar(vistaDe(m.x, m.y)) + '</td>'
                    + '<td><select class="oc" name="marcas_dano[' + i + '][tipo]">' + opciones + '</select></td>'
                    + '<td><input class="oc" maxlength="200" name="marcas_dano[' + i + '][observacion]" value="'
                        + escapar(m.observacion) + '"></td>'
                    + '<td class="q">'
                        + '<button type="button" class="os-quitar-marca" data-i="' + i
                        + '" aria-label="Quitar la marca ' + (i + 1) + '">×</button>'
                        // Van dentro de la celda a propósito: un input suelto en
                        // el <tr> lo saca el navegador fuera de la tabla y la
                        // posición no llegaría al servidor.
                        + '<input type="hidden" name="marcas_dano[' + i + '][x]" value="' + m.x + '">'
                        + '<input type="hidden" name="marcas_dano[' + i + '][y]" value="' + m.y + '">'
                    + '</td>'
                    + '</tr>';
            }).join('');

            vacio.hidden = marcas.length > 0;
        }

        imagen.addEventListener('click', function (evento) {
            if (marcas.length >= maximo) return;
            const caja2 = imagen.getBoundingClientRect();
            if (!caja2.width || !caja2.height) return;
            const x = Math.min(100, Math.max(0, ((evento.clientX - caja2.left) / caja2.width) * 100));
            const y = Math.min(100, Math.max(0, ((evento.clientY - caja2.top) / caja2.height) * 100));
            marcas.push({
                x: Math.round(x * 100) / 100,
                y: Math.round(y * 100) / 100,
                tipo: clavesTipo[0] || 'otro',
                observacion: '',
            });
            pintar();
        });

        // El valor tecleado se conserva en memoria: si no, repintar lo borraría.
        cuerpo.addEventListener('input', function (evento) {
            const campo = evento.target;
            const fila = campo.closest('tr');
            if (!fila) return;
            const i = Array.prototype.indexOf.call(cuerpo.children, fila);
            if (i < 0 || !marcas[i]) return;
            if (campo.name.endsWith('[tipo]')) marcas[i].tipo = campo.value;
            if (campo.name.endsWith('[observacion]')) marcas[i].observacion = campo.value;
        });

        cuerpo.addEventListener('click', function (evento) {
            const boton = evento.target.closest('.os-quitar-marca');
            if (!boton) return;
            marcas.splice(parseInt(boton.dataset.i, 10), 1);
            pintar();
        });

        pintar();
    })();

    // ------------------------------------------- Fotografías elegidas para subir
    (function () {
        const entrada = document.getElementById('osEvidInput');
        const aviso = document.getElementById('osEvidElegidas');
        if (!entrada || !aviso) return;
        entrada.addEventListener('change', function () {
            const n = entrada.files ? entrada.files.length : 0;
            aviso.textContent = n === 0 ? '' : (n === 1 ? '1 archivo' : n + ' archivos');
        });
    })();

    // ------------------------------------------------ Visor de fotografías
    (function () {
        const visor = document.getElementById('osVisor');
        const lista = document.getElementById('osEvidLista');
        if (!visor || !lista) return;

        const fotos = JSON.parse(lista.textContent || '[]');
        if (fotos.length === 0) return;

        const imagen = document.getElementById('osVisorImg');
        const titulo = document.getElementById('osVisorTitulo');
        const posicion = document.getElementById('osVisorPos');
        const aparte = document.getElementById('osVisorAbrir');
        const cerrar = document.getElementById('osVisorCerrar');
        const pasos = visor.querySelectorAll('.os-visor-paso');
        let actual = 0;
        let devolverFoco = null;

        function mostrar(i) {
            actual = (i + fotos.length) % fotos.length;
            const foto = fotos[actual];
            // La miniatura aparece al instante y la original la sustituye al
            // terminar de bajar: así el visor nunca se queda en blanco.
            imagen.src = foto.miniatura;
            imagen.alt = foto.titulo;
            const completa = new Image();
            completa.onload = function () {
                if (fotos[actual] === foto) imagen.src = foto.original;
            };
            completa.src = foto.original;

            titulo.textContent = foto.titulo;
            posicion.textContent = (actual + 1) + ' de ' + fotos.length + ' · ' + foto.peso;
            aparte.href = foto.original;
            // Con una sola fotografía las flechas sobran.
            pasos.forEach(function (b) { b.hidden = fotos.length < 2; });
        }

        function abrir(i) {
            devolverFoco = document.activeElement;
            mostrar(i);
            visor.hidden = false;
            document.body.classList.add('con-visor');
            cerrar.focus();
        }

        function cerrarVisor() {
            visor.hidden = true;
            document.body.classList.remove('con-visor');
            if (devolverFoco && typeof devolverFoco.focus === 'function') devolverFoco.focus();
            devolverFoco = null;
        }

        const boton = document.getElementById('osEvidVer');
        if (boton) boton.addEventListener('click', function () { abrir(0); });

        document.querySelectorAll('[data-ver-foto]').forEach(function (enlace) {
            enlace.addEventListener('click', function (evento) {
                evento.preventDefault();
                abrir(parseInt(enlace.dataset.verFoto, 10) || 0);
            });
        });

        visor.addEventListener('click', function (evento) {
            if (evento.target.closest('[data-cerrar-visor]')) { cerrarVisor(); return; }
            const paso = evento.target.closest('[data-paso]');
            if (paso) mostrar(actual + parseInt(paso.dataset.paso, 10));
        });

        document.addEventListener('keydown', function (evento) {
            if (visor.hidden) return;
            if (evento.key === 'Escape') { cerrarVisor(); return; }
            if (evento.key === 'ArrowLeft') mostrar(actual - 1);
            if (evento.key === 'ArrowRight') mostrar(actual + 1);
        });
    })();
    </script>
    @endpush
@endonce
