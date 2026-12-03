@extends('layouts.app')
@section('titulo', $proforma->exists ? $proforma->numero : 'Nueva proforma')
@section('contenido-class', 'contenido-ancho')
@section('body-class', 'proforma-focus doc-modo')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/documento.css') }}?v={{ @filemtime(public_path('css/documento.css')) ?: '1' }}">
<link rel="stylesheet" href="{{ asset('css/proformas.css') }}?v={{ @filemtime(public_path('css/proformas.css')) ?: '1' }}">
<style>.pf-quickfill input[type="search"]{height:32px;min-width:0;width:100%;box-sizing:border-box;border:1px solid #bdc6cf;border-radius:4px;background:#fff;padding:0 8px;font:inherit;font-size:12px}</style>
@endpush

@php
    $soloLectura = $soloLectura ?? false;
    $proformaContexto = $proforma->exists ? $proforma : null;
    $editable = ! $soloLectura;
    $valor = fn (string $campo, mixed $predeterminado = '') => old($campo, data_get($proforma, $campo, $predeterminado));
    $itemsRecibidos = collect(old('items', $itemsFormulario ?? []));
    $itemsAprobadosAnteriores = collect($itemsAprobadosAnteriores ?? $itemsRecibidos->filter(
        fn ($item) => (bool) data_get($item, 'es_heredado', false)
    ));
    // Lo ya aprobado se muestra DENTRO de su tabla, en verde y bloqueado, para
    // que la ampliación se lea como la continuación del mismo acuerdo y no
    // como otro documento. Las filas heredadas no llevan name: el servidor las
    // conserva por su cuenta y nunca llegan desde el formulario.
    $itemsEntrada = $itemsRecibidos;
    $porTipo = $itemsRecibidos
        ->sortBy(fn ($item) => (bool) data_get($item, 'es_heredado', false) ? 0 : 1)
        ->groupBy(fn ($item) => $item['tipo'] ?? '');
    // Solicitudes de desbloqueo ya registradas, para saber qué mostrar en cada
    // fila bloqueada. Una sola consulta por índice (proforma_id, estado).
    $desbloqueos = $proforma->exists
        ? \App\Models\ProformaItemDesbloqueo::where('proforma_id', $proforma->id)
            ->get()
            ->keyBy('proforma_item_id')
        : collect();
    $puedeAutorizar = auth()->user()->can('proformas.desbloquear_aprobado');
    $costoPorUt = (float) $valor('costo_por_ut_snapshot', 413);
    $iniciaAtencion = request()->routeIs('ordenes-servicio.create');
    $accionFormulario = $proforma->exists ? route('proformas.update', $proforma)
        : route($iniciaAtencion ? 'ordenes-servicio.store' : 'proformas.store');
    $estadoClase = 'estado-'.($proforma->estado ?: \App\Models\Proforma::BORRADOR);
    $esParteDos = $proforma->etapa_servicio === 'parte_2';
    $ordenRelacionada = $proforma->ordenServicio;
    $totalAprobadoAnterior = (float) ($totalAprobadoAnterior ?? $itemsAprobadosAnteriores->sum(
        fn ($item) => (float) data_get($item, 'total', 0)
    ));
    $totalAprobadoAnteriorNeto = $esParteDos
        ? (float) ($proforma->proformaAnterior?->total
            ?? max(0, $totalAprobadoAnterior - (float) $valor('descuento', 0)))
        : 0;
    $clientesParaJs = $clientes->map(fn ($cliente) => [
        'id' => $cliente->id,
        'nombre' => $cliente->nombre,
        'empresa' => $cliente->empresa,
        'contacto' => $cliente->persona_contacto,
        'nit' => $cliente->nit,
        'celular' => $cliente->celular,
        'telefono' => $cliente->telefono,
        'direccion' => $cliente->direccion,
        'email' => $cliente->email,
        'es_prueba' => str_starts_with((string) $cliente->nit, 'TEST-PROFORMA-'),
        'vehiculos' => $cliente->vehiculos->map(fn ($vehiculo) => [
            'id' => $vehiculo->id,
            'marca_serie' => $vehiculo->marca_serie,
            'modelo' => $vehiculo->modelo,
            'anio' => $vehiculo->anio,
            'motor' => $vehiculo->motor,
            'color' => $vehiculo->color,
            'chasis' => $vehiculo->chasis,
            'placa' => $vehiculo->placa,
            'kilometraje' => $vehiculo->kilometraje,
        ])->values(),
    ])->values();
@endphp

@section('content')
<div class="proforma-workspace">
    {{-- Cabecera compacta: referencia, estado y acciones secundarias.
         Todo lo que no es el documento se reduce a una sola linea. --}}
    <div class="doc-cabecera no-print">
        <div>
            <div class="doc-ruta">
                @if($proforma->ordenServicio)
                    <a href="{{ route('ordenes-servicio.show', $proforma->ordenServicio) }}">{{ $proforma->ordenServicio->numero }}</a> /
                @else
                    <a href="{{ route('proformas.index') }}">Proformas</a> /
                @endif
                {{ $esParteDos ? 'Ampliación' : 'Parte 1' }}
            </div>
            <div class="doc-ref">
                {{ $proforma->exists ? $proforma->numero : ($iniciaAtencion ? 'Nueva atención · Primera proforma' : 'Nueva proforma') }}
                <span class="estado {{ $estadoClase }}">{{ $proforma->estado_label ?? 'Borrador' }}</span>
            </div>
        </div>
        <div class="doc-derecha">
            @if($editable)
                <button type="button" class="btn btn-sec" id="verPrevia" aria-pressed="false">Vista previa</button>
            @else
                <button type="button" class="btn btn-sec" onclick="window.print()">Imprimir / PDF</button>
            @endif
        </div>
    </div>

    {{-- La vista previa es la misma hoja: solo se apaga lo editable. --}}
    @if($editable)
        <div class="doc-previa-barra">
            <x-icon name="eye" style="width:15px;height:15px;flex:none"/>
            Así lo verá el cliente
            <span class="doc-derecha">
                <button type="button" onclick="window.print()">Imprimir</button>
                <button type="button" id="salirPrevia">Volver a editar</button>
            </span>
        </div>
    @endif

    @if($errors->any())
        <div class="alerta alerta-error no-print">
            <b>No se pudo guardar.</b>
            <ul style="margin:6px 0 0 20px">
                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
    @endif

    @if($editable && ! $esParteDos)
        <section class="pf-quickfill no-print">
            <div><b>Reutilizar datos anteriores</b><span id="busquedaEstado" role="status" aria-live="polite">Busca y elige un resultado.</span></div>
            <label>
                <span>Cliente existente</span>
                <input type="search" id="clienteBusqueda" placeholder="Buscar nombre, empresa, NIT o placa" aria-label="Buscar cliente existente" autocomplete="off">
                <select id="clienteSelector">
                    <option value="">Nuevo cliente</option>
                    @foreach($clientes as $cliente)
                        <option value="{{ $cliente->id }}" @selected((string) old('cliente_id', $proforma->cliente_id) === (string) $cliente->id)>
                            {{ $cliente->empresa ?: $cliente->nombre }}{{ $cliente->nit ? ' · NIT '.$cliente->nit : '' }}
                        </option>
                    @endforeach
                </select>
            </label>
            <label>
                <span>Camión conocido</span>
                <input type="search" id="vehiculoBusqueda" placeholder="Buscar placa, chasis o modelo" aria-label="Buscar camión del cliente" autocomplete="off">
                <select id="vehiculoSelector"><option value="">Nuevo camión</option></select>
            </label>
            <button type="button" class="btn btn-sec" id="limpiarDatos">Limpiar hoja</button>
        </section>
    @endif

    @if($soloLectura && $proforma->estado === \App\Models\Proforma::EN_REVISION)
        @can('proformas.aceptar')
        <section class="pf-decision pf-decision-visible no-print" id="decisionCliente">
            <div class="pf-decision-heading">
                <div>
                    <span>{{ $esParteDos ? 'DECISIÓN DE LA AMPLIACIÓN' : 'ACEPTACIÓN DE LA PROFORMA INICIAL' }}</span>
                    <h2>{{ $esParteDos ? 'Registrar la decisión del cliente' : 'Registrar aceptación o firma' }}</h2>
                </div>
                <div class="pf-decision-total">
                    <span>Total del documento</span>
                    <b>Bs. {{ number_format((float) $proforma->total, 2, ',', '.') }}</b>
                </div>
            </div>
            <form method="POST" action="{{ route('proformas.aceptar', $proforma) }}">
                @csrf
                @if($esParteDos)
                    <div class="pf-item-decisions">
                        @foreach($proforma->items->reject(fn ($item) => (bool) data_get($item, 'es_heredado', false)) as $item)
                            <label>
                                <span>
                                    <b>{{ $item->descripcion }}</b>
                                    <small>Bs. {{ number_format((float) $item->total, 2, ',', '.') }}</small>
                                </span>
                                <select name="decisiones[{{ $item->id }}]" required>
                                    <option value="" disabled @selected($item->decision_cliente === 'pendiente')>Seleccionar decisión</option>
                                    <option value="aceptado" @selected($item->decision_cliente === 'aceptado')>Aceptado</option>
                                    <option value="rechazado" @selected($item->decision_cliente === 'rechazado')>Rechazado</option>
                                </select>
                            </label>
                        @endforeach
                    </div>
                @endif
                <div class="pf-decision-fields">
                    <label>Referencia opcional <input name="referencia"></label>
                    <label>Observación <textarea name="observacion" rows="2"></textarea></label>
                    <button class="btn btn-primario" type="submit">{{ $esParteDos ? 'Guardar decisiones y bloquear' : 'Aceptar y habilitar mantenimiento' }}</button>
                </div>
            </form>
            @unless($esParteDos)
                <details>
                    <summary>El cliente no acepta el servicio</summary>
                    <form method="POST" action="{{ route('proformas.rechazar', $proforma) }}">
                        @csrf
                        <label>Motivo del rechazo
                            <textarea name="motivo" rows="2" required minlength="5" maxlength="1000"></textarea>
                        </label>
                        <button class="btn btn-peligro" type="submit">Registrar rechazo completo</button>
                    </form>
                </details>
            @endunless
        </section>
        @endcan
    @endif

    @if($soloLectura && $proforma->estado === \App\Models\Proforma::ACEPTADA)
        <div class="pf-accepted no-print">
            <b>{{ $esParteDos ? 'Ampliación aceptada' : 'Proforma final aceptada' }}</b>
            <span>
                {{ $proforma->aceptada_at?->format('d/m/Y H:i') }}
                @if($proforma->aceptacion?->registradaPor) · registrada por {{ $proforma->aceptacion->registradaPor->name }} @endif
            </span>
            @if($proforma->ordenServicio)
                <a class="btn btn-primario btn-sm" href="{{ route('ordenes-servicio.show', $proforma->ordenServicio) }}">Volver al expediente</a>
            @elseif(! $esParteDos)
            @endif
        </div>
    @endif

    @if($soloLectura && $proforma->estado === \App\Models\Proforma::RECHAZADA)
        <div class="alerta alerta-aviso no-print">
            <b>El cliente rechazó el servicio.</b> {{ $proforma->motivo_anulacion }}
            @if($ordenRelacionada)
                <a href="{{ route('ordenes-servicio.show', $ordenRelacionada) }}">Ir a la OS para revisar su anulación autorizada</a>
            @endif
        </div>
    @endif

    <form id="proformaForm" method="POST" action="{{ $accionFormulario }}" autocomplete="off">
        @csrf
        @if($proforma->exists) @method('PUT') @endif
        <input type="hidden" name="cliente_id" id="clienteId" value="{{ old('cliente_id', $proforma->cliente_id) }}">
        <input type="hidden" name="vehiculo_id" id="vehiculoId" value="{{ old('vehiculo_id', $proforma->vehiculo_id) }}">

        <div class="proforma-sheet-scroll">
            <article class="proforma-sheet" id="proformaSheet">
                <header class="pf-brand-row">
                    {{-- Espacio reservado del logotipo. Se sustituye por la imagen
                         oficial en cuanto exista el archivo en public/img. --}}
                    <div class="pf-lkw-logo">
                        <b>Logotipo LKW</b>
                        <span class="pf-branch">{{ strtoupper($sucursal->ciudad ?: $sucursal->nombre) }}</span>
                    </div>

                    <div class="pf-titulo">
                        <h2>PROFORMA DE SERVICIO</h2>
                    </div>

                    <div class="pf-brand-side">
                        <div class="pf-meta-grid">
                            <label>OS</label>
                            <input name="referencia_os" value="{{ $valor('referencia_os') }}" placeholder="Pendiente" readonly>
                            <label>Fecha</label>
                            <input name="fecha" type="date" value="{{ old('fecha', optional($proforma->fecha)->format('Y-m-d') ?: now()->format('Y-m-d')) }}" required @disabled($soloLectura)>
                            <label>Nro.</label>
                            <input value="{{ $proforma->numero ?: 'Al guardar' }}" readonly>
                        </div>
                    </div>
                </header>

                <section class="pf-client-grid pf-box-grid {{ $esParteDos ? 'pf-signed-fields' : '' }}">
                    <label>Nombre del Cliente</label><input name="cliente_nombre" class="pf-emphasis" value="{{ $valor('cliente_nombre') }}" required @readonly($esParteDos) @disabled($soloLectura)>
                    <label>Celular</label><input name="cliente_celular" class="pf-emphasis pf-text-black" value="{{ $valor('cliente_celular') }}" @readonly($esParteDos) @disabled($soloLectura)>
                    <label>Empresa</label><input name="cliente_empresa" class="pf-emphasis" value="{{ $valor('cliente_empresa') }}" @readonly($esParteDos) @disabled($soloLectura)>
                    <label>Tel/Fax.</label><input name="cliente_telefono" value="{{ $valor('cliente_telefono') }}" @readonly($esParteDos) @disabled($soloLectura)>
                    <label>Persona de contacto</label><input name="cliente_contacto" class="pf-emphasis" value="{{ $valor('cliente_contacto') }}" @readonly($esParteDos) @disabled($soloLectura)>
                    <label>NIT</label><input name="cliente_nit" class="pf-emphasis pf-blue" value="{{ $valor('cliente_nit') }}" @readonly($esParteDos) @disabled($soloLectura)>
                    <label>Dirección</label><input name="cliente_direccion" value="{{ $valor('cliente_direccion') }}" @readonly($esParteDos) @disabled($soloLectura)>
                    <label>Email</label><input name="cliente_email" class="pf-blue" type="email" value="{{ $valor('cliente_email') }}" @readonly($esParteDos) @disabled($soloLectura)>
                </section>

                <section class="pf-vehicle-area {{ $esParteDos ? 'pf-signed-fields' : '' }}">
                    <div class="pf-vehicle-block">
                        <h3>DATOS DEL CAMIÓN</h3>
                        <div class="pf-vehicle-grid">
                            <label>MARCA-SERIE</label><input name="vehiculo_marca_serie" value="{{ $valor('vehiculo_marca_serie') }}" @readonly($esParteDos) @disabled($soloLectura)>
                            <label>MOTOR</label><input name="vehiculo_motor" value="{{ $valor('vehiculo_motor') }}" @readonly($esParteDos) @disabled($soloLectura)>
                            <label>AÑO</label><input name="vehiculo_anio" type="number" min="1900" max="{{ now()->year + 2 }}" value="{{ $valor('vehiculo_anio') }}" @readonly($esParteDos) @disabled($soloLectura)>
                            <label>COLOR</label><input name="vehiculo_color" value="{{ $valor('vehiculo_color') }}" @readonly($esParteDos) @disabled($soloLectura)>
                            <label>No CHASIS</label><input name="vehiculo_chasis" class="pf-emphasis" value="{{ $valor('vehiculo_chasis') }}" @readonly($esParteDos) @disabled($soloLectura)>
                            <label>PLACA</label><input name="vehiculo_placa" class="pf-emphasis" value="{{ $valor('vehiculo_placa') }}" @readonly($esParteDos) @disabled($soloLectura)>
                            <label>MODELO</label><input name="vehiculo_modelo" value="{{ $valor('vehiculo_modelo') }}" @readonly($esParteDos) @disabled($soloLectura)>
                            <label>KM.</label><input name="vehiculo_kilometraje" class="pf-emphasis" type="number" min="0" value="{{ $valor('vehiculo_kilometraje') }}" @readonly($esParteDos) @disabled($soloLectura)>
                        </div>
                    </div>
                    <div class="pf-vehicle-block">
                        <h3>DATOS DEL IMPLEMENTO</h3>
                        <div class="pf-implement-grid">
                            <label>DESCRIPCIÓN</label><input name="implemento_descripcion" value="{{ $valor('implemento_descripcion') }}" @readonly($esParteDos) @disabled($soloLectura)>
                            <label>MARCA</label><input name="implemento_marca" value="{{ $valor('implemento_marca') }}" @readonly($esParteDos) @disabled($soloLectura)>
                            <label>MODELO</label><input name="implemento_modelo" value="{{ $valor('implemento_modelo') }}" @readonly($esParteDos) @disabled($soloLectura)>
                            <label>AÑO</label><input name="implemento_anio" type="number" min="1900" max="{{ now()->year + 2 }}" value="{{ $valor('implemento_anio') }}" @readonly($esParteDos) @disabled($soloLectura)>
                        </div>
                    </div>
                </section>

                @if($esParteDos)
                    <h3 class="pf-sheet-heading">Trabajos del servicio · lo aprobado en verde, lo nuevo editable</h3>
                @endif

                @php
                    $filasManoObra = $porTipo->get('mano_obra', collect());
                    if ($filasManoObra->isEmpty()) $filasManoObra = collect([[]]);
                @endphp
                <section class="pf-section" data-section="mano_obra">
                    <table class="pf-table pf-entry-table">
                        <colgroup><col class="pf-col-num"><col><col class="pf-col-small"><col class="pf-col-code"><col class="pf-col-code"><col class="pf-col-money"><col class="pf-col-money"><col class="pf-col-action"></colgroup>
                        <thead><tr><th>Nº</th><th>Servicio de Mano de Obra-LKW</th><th>UT</th><th>COD-VW</th><th>COD-LKW</th><th>Bs. C/UT</th><th>Bs. Total</th><th class="no-print"></th></tr></thead>
                        <tbody>
                            @foreach($filasManoObra as $indice => $item)
                                @include('proformas._item-row', ['tipo' => 'mano_obra', 'key' => 'mano_obra_'.$indice, 'numero' => $loop->iteration, 'item' => $item, 'placeholder' => 'Trabajo a realizar', 'costoPorUt' => $costoPorUt, 'desbloqueos' => $desbloqueos, 'puedeAutorizar' => $puedeAutorizar, 'proforma' => $proforma])
                            @endforeach
                        </tbody>
                        <tfoot><tr><td colspan="6">Importe de Servicio Mano de Obra Bs</td><td><output class="pf-section-total">0.00</output></td><td class="no-print"></td></tr></tfoot>
                    </table>
                    @unless($soloLectura)<button type="button" class="pf-add-row no-print" data-template="tpl-mano_obra">+ Añadir trabajo</button>@endunless
                </section>

                @php
                    $filasTerceros = $porTipo->get('servicio_tercero', collect());
                    if ($filasTerceros->isEmpty()) $filasTerceros = collect([[]]);
                @endphp
                <section class="pf-section" data-section="servicio_tercero">
                    <table class="pf-table pf-entry-table">
                        <colgroup><col class="pf-col-num"><col><col class="pf-col-small"><col class="pf-col-code"><col class="pf-col-code"><col class="pf-col-money"><col class="pf-col-money"><col class="pf-col-action"></colgroup>
                        <thead><tr><th>Nº</th><th>SNK-LKW (SERVICIOS TERCEROS)</th><th>Cant.</th><th>Unidad</th><th>COD-LKW</th><th>Bs. C/U</th><th>Bs. Total</th><th class="no-print"></th></tr></thead>
                        <tbody>
                            @foreach($filasTerceros as $indice => $item)
                                @include('proformas._item-row', ['tipo' => 'servicio_tercero', 'key' => 'servicio_tercero_'.$indice, 'numero' => $loop->iteration, 'item' => $item, 'placeholder' => 'Servicio externo', 'costoPorUt' => $costoPorUt, 'desbloqueos' => $desbloqueos, 'puedeAutorizar' => $puedeAutorizar, 'proforma' => $proforma])
                            @endforeach
                        </tbody>
                        <tfoot><tr><td colspan="6">Importe de Servicios Terceros Bs</td><td><output class="pf-section-total">0.00</output></td><td class="no-print"></td></tr></tfoot>
                    </table>
                    @unless($soloLectura)<button type="button" class="pf-add-row no-print" data-template="tpl-servicio_tercero">+ Añadir servicio externo</button>@endunless
                </section>

                <section class="pf-two-sections">
                    @foreach([
                        'insumo_lavado' => ['Insumos y lavado-LKW', 'Importe de Insumos y Lavado Bs', 'Añadir insumo', 'Insumo o lavado'],
                        'lubricante' => ['Lubricantes y NK-LKW', 'Importe de Lubricantes y NK Bs', 'Añadir lubricante', 'Lubricante'],
                        'traslado' => ['Gastos de traslado', 'Importe de Traslados Bs', 'Añadir traslado', 'Traslado o desplazamiento'],
                    ] as $tipo => [$titulo, $totalTitulo, $agregar, $placeholder])
                        @php
                            $filas = $porTipo->get($tipo, collect());
                            if ($filas->isEmpty()) $filas = collect([[]]);
                        @endphp
                        <div class="pf-section" data-section="{{ $tipo }}">
                            <table class="pf-table pf-entry-table">
                                <thead><tr><th>Nº</th><th>{{ $titulo }}</th><th>Cant.</th><th>Unidad</th><th>COD-LKW</th><th>Bs. C/U</th><th>Bs. Total</th><th class="no-print"></th></tr></thead>
                                <tbody>
                                    @foreach($filas as $indice => $item)
                                        @include('proformas._item-row', ['tipo' => $tipo, 'key' => $tipo.'_'.$indice, 'numero' => $loop->iteration, 'item' => $item, 'placeholder' => $placeholder, 'costoPorUt' => $costoPorUt, 'desbloqueos' => $desbloqueos, 'puedeAutorizar' => $puedeAutorizar, 'proforma' => $proforma])
                                    @endforeach
                                </tbody>
                                <tfoot><tr><td colspan="6">{{ $totalTitulo }}</td><td><output class="pf-section-total">0.00</output></td><td class="no-print"></td></tr></tfoot>
                            </table>
                            @unless($soloLectura)<button type="button" class="pf-add-row no-print" data-template="tpl-{{ $tipo }}">+ {{ $agregar }}</button>@endunless
                        </div>
                    @endforeach
                </section>

                @php
                    $filasRepuestos = $porTipo->get('repuesto', collect());
                    if ($filasRepuestos->isEmpty()) $filasRepuestos = collect([[]]);
                @endphp
                <section class="pf-section pf-parts-section" data-section="repuesto" id="repuestosSection">
                    <div class="pf-internal-note no-print">
                        <div><b>Información interna de compras</b></div>
                        <button type="button" class="btn btn-sec btn-sm" id="toggleInterno"
                                aria-pressed="false" aria-controls="repuestosSection">Mostrar datos internos</button>
                    </div>
                    {{-- Con los datos internos visibles la tabla se desplaza dentro
                         de este contenedor; el resto de la hoja no se mueve. --}}
                    <div class="pf-tabla-scroll" tabindex="0" role="region" aria-label="Detalle de repuestos">
                    <table class="pf-table pf-entry-table pf-parts-table">
                        <colgroup>
                            <col class="pf-col-num"><col class="pf-col-part"><col class="pf-col-small"><col class="pf-col-code"><col class="pf-col-code"><col class="pf-col-money"><col class="pf-col-money">
                            <col class="pf-internal"><col class="pf-internal"><col class="pf-internal"><col class="pf-internal"><col class="pf-internal"><col class="pf-col-action">
                        </colgroup>
                        <thead><tr>
                            <th>Nº</th><th>Detalle de Repuestos-VW</th><th>Cant.</th><th>Unidad</th><th>COD-LKW</th><th>Bs. C/U</th><th>Bs. Total</th>
                            <th class="pf-internal">Estado</th><th class="pf-internal">Hansa</th><th class="pf-internal">Covimor</th><th class="pf-internal">Proveedor elegido</th><th class="pf-internal">Costo elegido</th><th class="no-print"></th>
                        </tr></thead>
                        <tbody>
                            @foreach($filasRepuestos as $indice => $item)
                                @include('proformas._item-row', ['tipo' => 'repuesto', 'key' => 'repuesto_'.$indice, 'numero' => $loop->iteration, 'item' => $item, 'placeholder' => 'Repuesto y plazo estimado', 'costoPorUt' => $costoPorUt, 'desbloqueos' => $desbloqueos, 'puedeAutorizar' => $puedeAutorizar, 'proforma' => $proforma])
                            @endforeach
                        </tbody>
                        <tfoot><tr><td colspan="6">Importe de Repuestos Bs</td><td><output class="pf-section-total">0.00</output></td><td colspan="5" class="pf-internal pf-cost-summary">Costo interno elegido: Bs. <output id="costoRepuestos">0.00</output></td><td class="no-print"></td></tr></tfoot>
                    </table>
                    </div>
                    @unless($soloLectura)<button type="button" class="pf-add-row no-print" data-template="tpl-repuesto">+ Añadir repuesto</button>@endunless
                </section>

                <section class="pf-summary">
                    <label class="pf-discount no-print {{ $esParteDos ? 'pf-signed-discount' : '' }}">
                        <span>{{ $esParteDos ? 'Descuento firmado (informativo) Bs.' : 'Descuento total Bs.' }}</span>
                        <input id="descuento" name="descuento" class="pf-number" type="number" min="0" step="0.01" value="{{ $valor('descuento', 0) }}" @readonly($esParteDos) @disabled($soloLectura)>
                    </label>
                    @if($esParteDos)
                        <div class="pf-cumulative-breakdown">
                            <span>Aprobado anteriormente <b>Bs. {{ number_format($totalAprobadoAnteriorNeto, 2, ',', '.') }}</b></span>
                            <span>Nuevo en esta ampliación <b>Bs. <output id="totalAmpliacion">0.00</output></b></span>
                        </div>
                    @endif
                    <div class="pf-grand-total"><span>{{ $esParteDos ? 'IMPORTE TOTAL ACTUALIZADO DEL SERVICIO' : 'IMPORTE TOTAL DEL SERVICIO' }}</span><b>Bs.</b><output id="totalGeneral">0.00</output></div>
                    <div class="pf-amount-words"><b>Son:</b><span id="totalEnPalabras">Total calculado por el sistema.</span></div>
                    <div class="pf-profit-box no-print">
                        <span>Indicador interno de beneficio</span>
                        <strong>Se calcula al cerrar la OS</strong>
                    </div>
                </section>

                <section class="pf-notes">
                    {{-- La nota del cliente vive una sola vez, en el pie de la hoja,
                         que es donde la imprime el formulario de LKW. Aqui solo
                         queda lo que nunca sale en el documento del cliente. --}}
                    <label class="pf-internal-note-field no-print"><b>Observaciones internas</b><textarea name="observaciones_internas" rows="2" @disabled($soloLectura)>{{ $valor('observaciones_internas') }}</textarea></label>
                </section>

                <footer class="pf-footer">
                    <label class="pf-note-campo">
                        <span class="no-print">Nota para el cliente</span>
                        <textarea class="pf-note" name="nota_cliente" rows="2"
                                  placeholder="Nota que verá el cliente en el documento"
                                  @disabled($soloLectura)>{{ $valor('nota_cliente') }}</textarea>
                    </label>
                    <p class="pf-payment">FORMA DE PAGO:
                        <input name="forma_pago" value="{{ $valor('forma_pago', 'Contra entrega de la unidad') }}" @disabled($soloLectura)>
                    </p>
                    <label class="pf-validity">VALIDEZ
                        <input name="validez_dias" type="number" min="1" max="365" value="{{ $valor('validez_dias', 10) }}" @disabled($soloLectura)> DÍAS
                    </label>
                    <b>{{ $sucursal->nombre }}</b>
                </footer>
            </article>
        </div>
    </form>

    @if($soloLectura && ! in_array($proforma->estado, [\App\Models\Proforma::ANULADA, \App\Models\Proforma::ACEPTADA], true))
        <div class="pf-danger-zone no-print">
            @can('proformas.anular')
                <details>
                    <summary>Anular esta proforma</summary>
                    <form method="POST" action="{{ route('proformas.anular', $proforma) }}">
                        @csrf
                        <input name="motivo" required minlength="5" maxlength="500" placeholder="Motivo de la anulación">
                        <button class="btn btn-peligro" type="submit">Anular</button>
                    </form>
                </details>
            @endcan
            @if($proforma->estado === \App\Models\Proforma::BORRADOR)
                @can('proformas.eliminar')
                    <form method="POST" action="{{ route('proformas.destroy', $proforma) }}" onsubmit="return confirm('¿Eliminar definitivamente este borrador?')">
                        @csrf @method('DELETE')
                        <button class="btn btn-peligro" type="submit">Eliminar borrador</button>
                    </form>
                @endcan
            @endif
        </div>
    @endif

    @if($soloLectura && $proformaContexto)
        {{-- Si el usuario no tiene el permiso general, solicita autorización
             para esta proforma concreta. La aprobación no abre el permiso
             para todo el sistema y se consume al ejecutar la acción. --}}
        @cannot('proformas.editar')
            @if($proforma->esEditable())
                <section class="card no-print" style="margin-top:12px">
                    <h3>¿Necesitas modificar esta proforma?</h3>
                    <p class="sub">La cuenta administradora debe autorizar el cambio sobre este documento.</p>
                    <form method="POST" action="{{ route('permisos.solicitudes.store') }}">
                        @csrf
                        <input type="hidden" name="permiso_slug" value="proformas.editar">
                        <input type="hidden" name="proforma_id" value="{{ $proforma->id }}">
                        <textarea name="motivo" rows="2" required minlength="5" maxlength="2000" placeholder="Explica qué necesitas corregir"></textarea>
                        <button class="btn btn-sec btn-sm" type="submit">Solicitar autorización para modificar</button>
                    </form>
                </section>
            @endif
        @endcannot
        @cannot('proformas.anular')
            @if(! in_array($proforma->estado, [\App\Models\Proforma::ANULADA, \App\Models\Proforma::ACEPTADA], true))
                <section class="card no-print" style="margin-top:12px">
                    <h3>¿Necesitas anular esta proforma?</h3>
                    <form method="POST" action="{{ route('permisos.solicitudes.store') }}">
                        @csrf
                        <input type="hidden" name="permiso_slug" value="proformas.anular">
                        <input type="hidden" name="proforma_id" value="{{ $proforma->id }}">
                        <textarea name="motivo" rows="2" required minlength="5" maxlength="2000" placeholder="Explica el motivo de la anulación"></textarea>
                        <button class="btn btn-sec btn-sm" type="submit">Solicitar autorización para anular</button>
                    </form>
                </section>
            @endif
        @endcannot
        @cannot('proformas.eliminar')
            @if($proforma->estado === \App\Models\Proforma::BORRADOR)
                <section class="card no-print" style="margin-top:12px">
                    <h3>¿Necesitas eliminar este borrador?</h3>
                    <form method="POST" action="{{ route('permisos.solicitudes.store') }}">
                        @csrf
                        <input type="hidden" name="permiso_slug" value="proformas.eliminar">
                        <input type="hidden" name="proforma_id" value="{{ $proforma->id }}">
                        <textarea name="motivo" rows="2" required minlength="5" maxlength="2000" placeholder="Explica por qué debe eliminarse"></textarea>
                        <button class="btn btn-sec btn-sm" type="submit">Solicitar autorización para eliminar</button>
                    </form>
                </section>
            @endif
        @endcannot
    @endif

    @php
        $solicitudesPendientes = $desbloqueos->filter(fn ($s) => $s->estaPendiente());
    @endphp
    @if($puedeAutorizar && $solicitudesPendientes->isNotEmpty())
        {{-- Fuera del formulario de la proforma: los formularios no se anidan.
             Este bloque solo lo ve quien tiene proformas.desbloquear_aprobado. --}}
        <section class="pf-autorizaciones no-print" id="autorizaciones">
            <h2>Cambios que esperan tu autorización</h2>
            @foreach($solicitudesPendientes as $solicitud)
                <form method="POST" action="{{ route('proformas.desbloqueos.resolver', [$proforma, $solicitud]) }}">
                    @csrf
                    <div>
                        <b>{{ $solicitud->item?->descripcion }}</b>
                        <span>{{ $solicitud->motivo }}</span>
                        <small>
                            Bs. {{ number_format((float) ($solicitud->item?->total ?? 0), 2, ',', '.') }}
                            · pedida por {{ $solicitud->solicitante?->name }}
                            · {{ $solicitud->created_at?->format('d/m/Y H:i') }}
                        </small>
                    </div>
                    <input name="observacion" placeholder="Observación (opcional)" maxlength="1000">
                    <button class="btn btn-sec btn-sm" type="submit" name="decision" value="rechazar">Rechazar</button>
                    <button class="btn btn-primario btn-sm" type="submit" name="decision" value="aprobar">Autorizar cambio</button>
                </form>
            @endforeach
        </section>
    @endif

    @if($esParteDos && $editable)
        {{-- Petición de cambio sobre un trabajo ya aprobado. Se abre desde el
             candado de la fila; autorizarla exige un permiso que el taller no tiene. --}}
        <div class="pf-desbloqueo-caja no-print" id="cajaDesbloqueo" hidden>
            <form method="POST" action="{{ route('proformas.desbloqueos.solicitar', $proforma) }}">
                @csrf
                <input type="hidden" name="proforma_item_id" id="desbloqueoItemId">
                <b>Pedir autorización para cambiar un trabajo aprobado</b>
                <p id="desbloqueoDescripcion"></p>
                <label>
                    <span>Motivo del cambio</span>
                    <textarea name="motivo" rows="2" required minlength="10" maxlength="1000"></textarea>
                </label>
                <div class="pf-desbloqueo-acciones">
                    <button type="button" class="btn btn-sec" id="cancelarDesbloqueo">Cancelar</button>
                    <button type="submit" class="btn btn-primario">Enviar solicitud</button>
                </div>
            </form>
        </div>
    @endif

    {{-- Una sola linea al pie: total del documento y las acciones del estado actual. --}}
    <div class="doc-barra no-print">
        <span class="doc-total">
            {{ $esParteDos ? 'Total actualizado' : 'Total del servicio' }}
            <b>Bs. <output id="totalBarra">{{ number_format((float) $proforma->total, 2, ',', '.') }}</output></b>
        </span>
        @if($editable)
            <span class="doc-sep"></span>
            <span class="demo-save" id="estadoGuardado"><span></span> Sin cambios</span>
            <span class="doc-acciones">
                <a class="btn btn-sec" href="{{ $proforma->exists ? route('proformas.show', $proforma) : route('proformas.index') }}">Cancelar</a>
                <button class="btn btn-sec" type="submit" name="accion" value="guardar" form="proformaForm">Guardar borrador</button>
                <button class="btn btn-primario" type="submit" name="accion" value="enviar" form="proformaForm">Guardar y revisar con cliente</button>
            </span>
        @else
            <span class="doc-acciones">
                @if($ordenRelacionada)
                    <a class="btn btn-sec" href="{{ route('ordenes-servicio.show', $ordenRelacionada) }}">Volver al expediente</a>
                @endif
                @if($proforma->estado === \App\Models\Proforma::EN_REVISION)
                    @can('proformas.aceptar')
                        <a class="btn btn-primario" href="#decisionCliente">Registrar decisión del cliente</a>
                    @endcan
                @elseif($proforma->estado === \App\Models\Proforma::ACEPTADA && ! $ordenRelacionada && ! $esParteDos)
                    @can('ordenes_servicio.crear')
                        <form class="pf-inline-action" method="POST" action="{{ route('ordenes-servicio.desde-proforma', $proforma) }}">
                            @csrf
                            <button class="btn btn-primario" type="submit">Abrir OS y comenzar Parte 2</button>
                        </form>
                    @endcan
                @elseif($proforma->esEditable())
                    @can('proformas.editar')
                        <a class="btn btn-primario" href="{{ route('proformas.edit', $proforma) }}">Editar</a>
                    @endcan
                @endif
            </span>
        @endif
    </div>
</div>

@unless($soloLectura)
    @foreach(\App\Models\ProformaItem::TIPOS as $tipoPlantilla)
        <template id="tpl-{{ $tipoPlantilla }}">
            @include('proformas._item-row', [
                'tipo' => $tipoPlantilla,
                'key' => '__KEY__',
                'numero' => 1,
                'item' => [],
                'placeholder' => 'Descripción',
                'costoPorUt' => $costoPorUt,
                'soloLectura' => false,
            ])
        </template>
    @endforeach
@endunless
@endsection

@push('scripts')
<script>
(function () {
    const sheet = document.getElementById('proformaSheet');
    const form = document.getElementById('proformaForm');
    const readOnly = @json($soloLectura);
    const isPartTwo = @json($esParteDos);
    const previousApprovedTotal = @json($totalAprobadoAnteriorNeto);
    const resaleFactors = @json(data_get($proforma->parametros_economicos_snapshot, 'factores_reventa', []));
    const money = new Intl.NumberFormat('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const clientes = @json($clientesParaJs);
    const clientSearchUrl = @json(route('clientes.buscar'));
    const vehicleSearchUrl = @json(route('clientes.vehiculos', ['cliente' => '__CLIENTE__']));
    let changed = false;
    let rowSequence = Date.now();

    function numeric(element) {
        const value = Number.parseFloat(element?.value ?? element?.dataset?.value ?? element?.textContent ?? '0');
        return Number.isFinite(value) ? value : 0;
    }

    function markChanged() {
        if (readOnly) return;
        changed = true;
        const state = document.getElementById('estadoGuardado');
        if (state) {
            state.classList.add('changed');
            state.lastChild.textContent = ' Cambios sin guardar';
        }
    }

    function calculate() {
        let grandTotal = 0;
        let internalCost = 0;
        sheet.querySelectorAll('.pf-section[data-section]').forEach(function (section) {
            let sectionTotal = 0;
            section.querySelectorAll('tbody .pf-calc-row').forEach(function (row) {
                // Las filas heredadas son de solo lectura: llevan su importe fijo,
                // no tienen campos que calcular y su total ya está aprobado. El
                // pie de cada sección sigue siendo el importe de ESTA ampliación,
                // y el desglose de abajo separa lo anterior de lo nuevo.
                if (row.dataset.heredado) return;
                const description = row.querySelector('[name$="[descripcion]"]')?.value?.trim();
                const countsTowardsTotal = row.dataset.decision !== 'rechazado';
                const total = row.dataset.tipo === 'mano_obra'
                    ? numeric(row.querySelector('.pf-ut')) * numeric(row.querySelector('.pf-cut'))
                    : numeric(row.querySelector('.pf-qty')) * numeric(row.querySelector('.pf-unit'));
                row.querySelector('.pf-total').textContent = money.format(description ? total : 0);
                if (description && countsTowardsTotal) sectionTotal += total;
                if (description && countsTowardsTotal && row.dataset.tipo === 'repuesto') {
                    internalCost += numeric(row.querySelector('.pf-qty')) * numeric(row.querySelector('.pf-cost-chosen'));
                }
            });
            section.querySelector('.pf-section-total').textContent = money.format(sectionTotal);
            grandTotal += sectionTotal;
        });
        const discount = numeric(document.getElementById('descuento'));
        // En Parte 2, previousApprovedTotal ya es el importe NETO firmado.
        // El descuento histórico se muestra como referencia, pero no se vuelve
        // a restar: la ampliación suma únicamente sus trabajos nuevos.
        const currentTotal = Math.max(0, grandTotal - (isPartTwo ? 0 : discount));
        const extensionTotal = document.getElementById('totalAmpliacion');
        if (extensionTotal) extensionTotal.textContent = money.format(currentTotal);
        const totalDocumento = money.format(previousApprovedTotal + currentTotal);
        document.getElementById('totalGeneral').textContent = totalDocumento;
        document.getElementById('costoRepuestos').textContent = money.format(internalCost);
        // La barra inferior muestra siempre el mismo total que la hoja.
        const totalBarra = document.getElementById('totalBarra');
        if (totalBarra) totalBarra.textContent = totalDocumento;
    }

    // La sugerencia nunca reemplaza automáticamente un precio escrito.
    // Se aplica de manera consciente y el servidor guarda el precio enviado.
    sheet.addEventListener('click', function (event) {
        const button = event.target.closest('.pf-aplicar-sugerencia');
        if (!button || readOnly) return;
        const row = button.closest('.pf-calc-row');
        const factorKey = row.dataset.tipo === 'repuesto' && resaleFactors?.repuesto_valor_agregado
            ? 'repuesto_valor_agregado' : row.dataset.tipo;
        const factor = Number(resaleFactors?.[factorKey]);
        const costInput = row.querySelector('[name$="[costo_compra_unitario]"]');
        const price = row.querySelector('.pf-unit');
        if (!costInput || costInput.value === '' || !price || !(factor > 0)) return;
        price.value = (numeric(costInput) * factor).toFixed(2);
        markChanged();
        calculate();
    });

    function renumber(section) {
        section.querySelectorAll('tbody .pf-row-number').forEach(function (cell, index) {
            cell.querySelector('.pf-row-number-label').textContent = String(index + 1);
        });
    }

    function setValue(name, value) {
        const input = form.elements.namedItem(name);
        if (input) input.value = value ?? '';
    }

    function fillClient(client) {
        document.getElementById('clienteId').value = client?.id ?? '';
        setValue('cliente_nombre', client?.nombre);
        setValue('cliente_empresa', client?.empresa);
        setValue('cliente_contacto', client?.contacto);
        setValue('cliente_nit', client?.nit);
        setValue('cliente_celular', client?.celular);
        setValue('cliente_telefono', client?.telefono);
        setValue('cliente_direccion', client?.direccion);
        setValue('cliente_email', client?.email);
    }

    function fillVehicle(vehicle) {
        document.getElementById('vehiculoId').value = vehicle?.id ?? '';
        setValue('vehiculo_marca_serie', vehicle?.marca_serie);
        setValue('vehiculo_modelo', vehicle?.modelo);
        setValue('vehiculo_anio', vehicle?.anio);
        setValue('vehiculo_motor', vehicle?.motor);
        setValue('vehiculo_color', vehicle?.color);
        setValue('vehiculo_chasis', vehicle?.chasis);
        setValue('vehiculo_placa', vehicle?.placa);
        setValue('vehiculo_kilometraje', vehicle?.kilometraje);
    }

    function fillDemoDocument() {
        setValue('implemento_descripcion', 'Torna mesa');
        setValue('implemento_marca', 'Brasil');
        setValue('implemento_modelo', 'Implemento de prueba');
        setValue('implemento_anio', 2021);
        setValue('nota_cliente', 'Proforma de prueba para recorrer el proceso del sistema.');
        setValue('observaciones_internas', 'Documento generado únicamente para pruebas.');

        const laborRow = sheet.querySelector('.pf-section[data-section="mano_obra"] tbody .pf-calc-row');
        if (laborRow) {
            laborRow.querySelector('[name$="[descripcion]"]').value = 'Diagnóstico general y revisión del sistema frontal';
            laborRow.querySelector('.pf-ut').value = '1.5';
            const code = laborRow.querySelector('[name$="[codigo_lkw]"]');
            if (code) code.value = 'MO-PRUEBA-01';
        }

        const partRow = sheet.querySelector('.pf-section[data-section="repuesto"] tbody .pf-calc-row');
        if (partRow) {
            partRow.querySelector('[name$="[descripcion]"]').value = 'Filtro de prueba';
            partRow.querySelector('.pf-qty').value = '1';
            partRow.querySelector('[name$="[unidad]"]').value = 'pz';
            partRow.querySelector('[name$="[codigo_lkw]"]').value = 'REP-PRUEBA-01';
            partRow.querySelector('.pf-unit').value = '250';
            partRow.querySelector('.pf-quote-hansa').value = '170';
            partRow.querySelector('.pf-quote-covimor').value = '160';
            partRow.querySelector('.pf-provider').value = 'Covimor';
            partRow.querySelector('.pf-cost-chosen').value = '160';
            partRow.querySelector('.pf-state').value = 'cotizado';
        }
    }

    function populateVehicles(vehicles, selectedId) {
        const selector = document.getElementById('vehiculoSelector');
        if (!selector) return;
        selector.innerHTML = '<option value="">Nuevo camión</option>';
        (vehicles ?? []).forEach(function (vehicle) {
            const option = document.createElement('option');
            option.value = vehicle.id;
            option.textContent = [vehicle.placa || 'Sin placa', vehicle.marca_serie, vehicle.modelo].filter(Boolean).join(' · ');
            option.selected = String(vehicle.id) === String(selectedId || '');
            selector.appendChild(option);
        });
    }

    if (!readOnly) {
        const clientSelector = document.getElementById('clienteSelector');
        const vehicleSelector = document.getElementById('vehiculoSelector');
        const clientSearch = document.getElementById('clienteBusqueda');
        const vehicleSearch = document.getElementById('vehiculoBusqueda');
        const searchStatus = document.getElementById('busquedaEstado');
        const clientCache = new Map(clientes.map(client => [String(client.id), client]));
        let vehicles = clientCache.get(String(document.getElementById('clienteId').value))?.vehiculos ?? [];
        let clientRequest;
        let vehicleRequest;
        let clientTimer;
        let vehicleTimer;
        populateVehicles(vehicles, document.getElementById('vehiculoId').value);

        function status(text) {
            if (searchStatus) searchStatus.textContent = text;
        }

        function populateClients(results) {
            const selectedId = clientSelector.value;
            const options = new Map(results.map(client => [String(client.id), client]));
            clientes.filter(client => client.es_prueba).forEach(client => options.set(String(client.id), client));
            if (clientCache.has(selectedId)) options.set(selectedId, clientCache.get(selectedId));
            clientCache.clear();
            clientSelector.innerHTML = '<option value="">Nuevo cliente</option>';
            options.forEach(function (client, id) {
                clientCache.set(id, client);
                const option = document.createElement('option');
                option.value = id;
                option.textContent = (client.empresa || client.nombre) + (client.nit ? ' · NIT ' + client.nit : '');
                option.selected = id === selectedId;
                clientSelector.appendChild(option);
            });
        }

        async function searchClients() {
            clientRequest?.abort();
            clientRequest = new AbortController();
            status('Buscando clientes…');
            try {
                const url = new URL(clientSearchUrl, window.location.origin);
                url.searchParams.set('q', clientSearch.value.trim());
                const response = await fetch(url, {signal: clientRequest.signal, headers: {'Accept': 'application/json'}});
                if (!response.ok) throw new Error('search');
                const data = await response.json();
                populateClients(data.clientes);
                status(data.clientes.length ? 'Elige un cliente. Máximo 20 resultados.' : 'Sin coincidencias; puedes escribir un cliente nuevo.');
            } catch (error) {
                if (error.name !== 'AbortError') status('No se pudo buscar. Los datos escritos se conservan.');
            }
        }

        async function searchVehicles(autoChooseOnly = false) {
            vehicleRequest?.abort();
            const clientId = clientSelector?.value;
            if (!clientId) return;
            const vehicleFields = Array.from(form.querySelectorAll('[name^="vehiculo_"]'));
            const originalValues = vehicleFields.map(field => field.value);
            vehicleRequest = new AbortController();
            try {
                const url = new URL(vehicleSearchUrl.replace('__CLIENTE__', clientId), window.location.origin);
                url.searchParams.set('q', vehicleSearch.value.trim());
                const response = await fetch(url, {signal: vehicleRequest.signal, headers: {'Accept': 'application/json'}});
                if (!response.ok) throw new Error('search');
                const data = await response.json();
                if (clientSelector.value !== clientId) return;
                const selectedId = document.getElementById('vehiculoId').value;
                const selected = vehicles.find(vehicle => String(vehicle.id) === selectedId);
                vehicles = data.vehiculos;
                if (selected && !vehicles.some(vehicle => String(vehicle.id) === selectedId)) vehicles.push(selected);
                const unchanged = vehicleFields.every((field, index) => field.value === originalValues[index]);
                if (autoChooseOnly && unchanged && vehicles.length === 1 && !selectedId) {
                    fillVehicle(vehicles[0]);
                    populateVehicles(vehicles, vehicles[0].id);
                } else {
                    populateVehicles(vehicles, selectedId);
                }
                status(data.vehiculos.length ? 'Elige un camión. Máximo 20 resultados por búsqueda.' : 'Sin camiones coincidentes; puedes escribir uno nuevo.');
            } catch (error) {
                if (error.name !== 'AbortError') status('No se pudo buscar camiones. Los datos escritos se conservan.');
            }
        }

        clientSearch?.addEventListener('input', function () {
            clientRequest?.abort();
            clearTimeout(clientTimer);
            clientTimer = setTimeout(searchClients, 300);
        });
        vehicleSearch?.addEventListener('input', function () {
            vehicleRequest?.abort();
            clearTimeout(vehicleTimer);
            vehicleTimer = setTimeout(() => searchVehicles(), 300);
        });

        clientSelector?.addEventListener('change', function () {
            vehicleRequest?.abort();
            clearTimeout(vehicleTimer);
            const client = clientCache.get(this.value);
            document.getElementById('clienteId').value = client?.id ?? '';
            document.getElementById('vehiculoId').value = '';
            if (client) fillClient(client);
            vehicleSearch.value = '';
            vehicles = client?.vehiculos ?? [];
            const onlyVehicle = client?.vehiculos?.length === 1 ? client.vehiculos[0] : null;
            if (onlyVehicle) fillVehicle(onlyVehicle);
            populateVehicles(vehicles, onlyVehicle?.id);
            if (client && !client.vehiculos) searchVehicles(true);
            if (client?.es_prueba) fillDemoDocument();
            calculate();
            markChanged();
        });
        vehicleSelector?.addEventListener('change', function () {
            const vehicle = vehicles.find(item => String(item.id) === this.value);
            document.getElementById('vehiculoId').value = vehicle?.id ?? '';
            if (vehicle) fillVehicle(vehicle);
            markChanged();
        });
        document.getElementById('limpiarDatos')?.addEventListener('click', function () {
            clientRequest?.abort();
            vehicleRequest?.abort();
            clearTimeout(clientTimer);
            clearTimeout(vehicleTimer);
            clientSearch.value = '';
            vehicleSearch.value = '';
            clientSelector.value = '';
            vehicles = [];
            populateVehicles([], null);
            fillClient(null);
            fillVehicle(null);
            status('Busca y elige un resultado.');
            markChanged();
        });

        sheet.addEventListener('input', function () {
            calculate();
            markChanged();
        });
        sheet.addEventListener('change', function (event) {
            const provider = event.target.closest('.pf-provider');
            if (provider) {
                const row = provider.closest('tr');
                if (provider.value.toLowerCase() === 'hansa') row.querySelector('.pf-cost-chosen').value = row.querySelector('.pf-quote-hansa').value;
                if (provider.value.toLowerCase() === 'covimor') row.querySelector('.pf-cost-chosen').value = row.querySelector('.pf-quote-covimor').value;
                calculate();
            }
            markChanged();
        });
        sheet.addEventListener('click', function (event) {
            const remove = event.target.closest('.pf-remove');
            if (remove) {
                const section = remove.closest('.pf-section');
                const rows = section.querySelectorAll('tbody .pf-calc-row');
                if (rows.length === 1) {
                    rows[0].querySelectorAll('input:not([type=hidden])').forEach(input => input.value = '');
                } else {
                    remove.closest('tr').remove();
                }
                renumber(section);
                calculate();
                markChanged();
                return;
            }
            const add = event.target.closest('.pf-add-row');
            if (!add) return;
            const section = add.closest('.pf-section');
            const template = document.getElementById(add.dataset.template);
            const html = template.innerHTML.replaceAll('__KEY__', 'n'+(++rowSequence));
            section.querySelector('tbody').insertAdjacentHTML('beforeend', html);
            renumber(section);
            section.querySelector('tbody tr:last-child input:not([type=hidden])')?.focus();
            markChanged();
        });
        form.addEventListener('submit', function () { changed = false; });
        window.addEventListener('beforeunload', function (event) {
            if (!changed) return;
            event.preventDefault();
            event.returnValue = '';
        });
    }

    document.getElementById('toggleInterno')?.addEventListener('click', function () {
        const section = document.getElementById('repuestosSection');
        section.classList.toggle('mostrar-interno');
        this.setAttribute('aria-pressed', section.classList.contains('mostrar-interno') ? 'true' : 'false');
        this.textContent = section.classList.contains('mostrar-interno') ? 'Ocultar datos internos' : 'Mostrar datos internos';
    });

    // ---------------------------------------------------------------- Vista previa
    // Es la misma hoja. Se bloquea de verdad (foco y teclado incluidos) con
    // 'inert', que es reversible y conserva todos los valores del formulario.
    // Si el navegador no lo soporta, se marcan los campos como readonly y se
    // sacan del orden de tabulacion; nunca se usa 'disabled', para que ningun
    // dato quede fuera del envio.
    const admiteInert = 'inert' in HTMLElement.prototype;

    function bloquearHoja(bloquear) {
        if (!sheet) return;
        if (admiteInert) {
            sheet.inert = bloquear;
            return;
        }
        sheet.querySelectorAll('input, select, textarea, button, [tabindex]').forEach(function (campo) {
            if (bloquear) {
                if (campo.matches('input, textarea') && !campo.readOnly) {
                    campo.readOnly = true;
                    campo.dataset.previaReadonly = '1';
                }
                if (campo.getAttribute('tabindex') === null) {
                    campo.setAttribute('tabindex', '-1');
                    campo.dataset.previaTabindex = '1';
                }
                campo.setAttribute('aria-disabled', 'true');
            } else {
                if (campo.dataset.previaReadonly) {
                    campo.readOnly = false;
                    delete campo.dataset.previaReadonly;
                }
                if (campo.dataset.previaTabindex) {
                    campo.removeAttribute('tabindex');
                    delete campo.dataset.previaTabindex;
                }
                campo.removeAttribute('aria-disabled');
            }
        });
    }

    function salirDePrevia() {
        if (!document.body.classList.contains('previa')) return;
        document.body.classList.remove('previa');
        bloquearHoja(false);
        const boton = document.getElementById('verPrevia');
        boton?.setAttribute('aria-pressed', 'false');
        boton?.focus();
    }

    document.getElementById('verPrevia')?.addEventListener('click', function () {
        // El cliente nunca debe ver los datos internos, ni siquiera abiertos.
        document.getElementById('repuestosSection')?.classList.remove('mostrar-interno');
        const interno = document.getElementById('toggleInterno');
        if (interno) {
            interno.textContent = 'Mostrar datos internos';
            interno.setAttribute('aria-pressed', 'false');
        }
        document.body.classList.add('previa');
        bloquearHoja(true);
        this.setAttribute('aria-pressed', 'true');
        window.scrollTo(0, 0);
        document.getElementById('salirPrevia')?.focus();
    });
    document.getElementById('salirPrevia')?.addEventListener('click', salirDePrevia);
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') salirDePrevia();
    });

    // Solicitud de cambio sobre un trabajo aprobado.
    const cajaDesbloqueo = document.getElementById('cajaDesbloqueo');
    document.addEventListener('click', function (evento) {
        const candado = evento.target.closest('.pf-pedir-desbloqueo');
        if (candado && cajaDesbloqueo) {
            document.getElementById('desbloqueoItemId').value = candado.dataset.item;
            document.getElementById('desbloqueoDescripcion').textContent = candado.dataset.descripcion || '';
            cajaDesbloqueo.hidden = false;
            cajaDesbloqueo.scrollIntoView({ behavior: 'smooth', block: 'center' });
            cajaDesbloqueo.querySelector('textarea')?.focus();
            return;
        }
        if (evento.target.id === 'cancelarDesbloqueo' && cajaDesbloqueo) {
            cajaDesbloqueo.hidden = true;
        }
    });

    calculate();
})();
</script>
@endpush
