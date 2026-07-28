@extends('layouts.app')
@section('titulo', $proforma->exists ? $proforma->numero : 'Nueva proforma')
@section('contenido-class', 'contenido-ancho')
@section('body-class', 'proforma-focus')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/proformas.css') }}?v={{ @filemtime(public_path('css/proformas.css')) ?: '1' }}">
@endpush

@php
    $soloLectura = $soloLectura ?? false;
    $editable = ! $soloLectura;
    $valor = fn (string $campo, mixed $predeterminado = '') => old($campo, data_get($proforma, $campo, $predeterminado));
    $itemsRecibidos = collect(old('items', $itemsFormulario ?? []));
    $itemsAprobadosAnteriores = collect($itemsAprobadosAnteriores ?? $itemsRecibidos->filter(
        fn ($item) => (bool) data_get($item, 'es_heredado', false)
    ));
    $itemsEntrada = $itemsRecibidos->reject(
        fn ($item) => (bool) data_get($item, 'es_heredado', false)
    );
    $porTipo = $itemsEntrada->groupBy(fn ($item) => $item['tipo'] ?? '');
    $costoPorUt = (float) $valor('costo_por_ut_snapshot', 413);
    $accionFormulario = $proforma->exists ? route('proformas.update', $proforma) : route('proformas.store');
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
    <div class="proforma-toolbar no-print">
        <div>
            <div class="migas">
                <a href="{{ route('home') }}">Inicio</a> /
                @if($proforma->ordenServicio)
                    <a href="{{ route('ordenes-servicio.show', $proforma->ordenServicio) }}">{{ $proforma->ordenServicio->numero }}</a> /
                @else
                    <a href="{{ route('proformas.index') }}">Proformas</a> /
                @endif
                {{ $proforma->exists ? $proforma->numero : 'Nueva' }}
            </div>
            <div class="proforma-toolbar-title">
                <h1>{{ $proforma->exists ? $proforma->numero : 'Nueva proforma de servicio' }}</h1>
                <span class="estado {{ $estadoClase }}">{{ $proforma->estado_label ?? 'Borrador' }}</span>
            </div>
            <p>{{ $esParteDos
                ? 'Parte 2: comunicar y acordar con el cliente los trabajos adicionales detectados en taller.'
                : 'Parte 1: acordar con el cliente el trabajo inicial antes de abrir la orden de servicio.' }}</p>
        </div>
        <div class="proforma-toolbar-actions">
            @if($editable)
                @if($ordenRelacionada)
                    <a class="btn btn-sec" href="{{ route('ordenes-servicio.show', $ordenRelacionada) }}">Volver al expediente</a>
                @endif
                <span class="demo-save" id="estadoGuardado"><span></span> Sin cambios</span>
                <a class="btn btn-sec" href="{{ $proforma->exists ? route('proformas.show', $proforma) : route('proformas.index') }}">Cancelar</a>
                <button class="btn btn-sec" type="submit" name="accion" value="guardar" form="proformaForm">Guardar borrador</button>
                <button class="btn btn-primario" type="submit" name="accion" value="enviar" form="proformaForm">Guardar y revisar con cliente</button>
            @else
                <button type="button" class="btn btn-sec" onclick="window.print()">Imprimir / PDF</button>
                @if($proforma->estado === \App\Models\Proforma::EN_REVISION)
                    @can('proformas.aceptar')
                        <a class="btn btn-primario" href="#decisionCliente">Registrar decisión del cliente</a>
                    @endcan
                @elseif($proforma->estado === \App\Models\Proforma::ACEPTADA && $ordenRelacionada)
                    <a class="btn btn-primario" href="{{ route('ordenes-servicio.show', $ordenRelacionada) }}">Volver al expediente</a>
                @elseif($proforma->estado === \App\Models\Proforma::ACEPTADA && ! $esParteDos)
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
            @endif
        </div>
    </div>

    <section class="pf-expediente-bar no-print">
        <div class="pf-expediente-identidad">
            <span>EXPEDIENTE DE SERVICIO</span>
            <strong>{{ $proforma->cliente_empresa ?: ($proforma->cliente_nombre ?: 'Nuevo cliente') }}</strong>
            @if($proforma->cliente_empresa && $proforma->cliente_nombre)
                <small>{{ $proforma->cliente_nombre }}</small>
            @endif
        </div>
        <div class="pf-expediente-vehiculo">
            <span>CAMIÓN</span>
            <strong>{{ $proforma->vehiculo_placa ?: 'Sin placa' }}</strong>
            <small>{{ trim($proforma->vehiculo_marca_serie.' '.$proforma->vehiculo_modelo) ?: 'Vehículo por registrar' }}</small>
        </div>
        <div class="pf-expediente-os">
            <span>ORDEN DE SERVICIO</span>
            @if($ordenRelacionada)
                <a href="{{ route('ordenes-servicio.show', $ordenRelacionada) }}">{{ $ordenRelacionada->numero }}</a>
                <small>Parte 2 en curso</small>
            @else
                <strong>Pendiente</strong>
                <small>Se abre tras aceptar la proforma inicial</small>
            @endif
        </div>
    </section>

    <div class="pf-flow no-print">
        <div class="{{ $esParteDos ? 'completo' : 'activo' }}"><b>1</b><span><strong>Proforma inicial</strong><small>Acuerdo con el cliente</small></span></div>
        <div class="{{ $esParteDos ? 'activo' : '' }}"><b>2</b><span><strong>Trabajo y OS</strong><small>{{ $esParteDos ? 'Ampliación durante mantenimiento' : 'Se habilita después de aceptar' }}</small></span></div>
        <div><b>3</b><span><strong>Cierre</strong><small>Documento listo para facturación</small></span></div>
    </div>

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
            <div>
                <b>Reutilizar datos anteriores</b>
                <span>Busca un cliente y su camión; luego puedes corregir cualquier dato en la hoja.</span>
            </div>
            <label>
                <span>Cliente existente</span>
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
                <select id="vehiculoSelector"><option value="">Nuevo camión</option></select>
            </label>
            <button type="button" class="btn btn-sec" id="limpiarDatos">Limpiar hoja</button>
        </section>
    @endif

    @if($esParteDos && $editable)
        <section class="pf-signed-data-lock no-print" id="datosAcuerdoBloqueados">
            <span class="pf-signed-data-lock-icon"><x-icon name="lock" /></span>
            <div>
                <b>Datos del acuerdo inicial bloqueados</b>
                <p>
                    El cliente, el camión, el implemento y el descuento pertenecen al acuerdo ya firmado.
                    En esta ampliación solo debes agregar los trabajos nuevos detectados durante el mantenimiento.
                </p>
            </div>
        </section>
    @endif

    @if($soloLectura && $proforma->estado === \App\Models\Proforma::EN_REVISION)
        @can('proformas.aceptar')
        <section class="pf-decision pf-decision-visible no-print" id="decisionCliente">
            <div class="pf-decision-heading">
                <div>
                    <span>{{ $esParteDos ? 'DECISIÓN DE LA AMPLIACIÓN' : 'ACEPTACIÓN DE LA PROFORMA INICIAL' }}</span>
                    <h2>{{ $esParteDos ? 'Registrar la decisión del cliente' : 'Registrar aceptación o firma' }}</h2>
                    <p>{{ $esParteDos
                        ? 'Confirma cada trabajo nuevo con el cliente. Lo aprobado anteriormente permanece bloqueado.'
                        : 'Confirma el acuerdo final para bloquear esta proforma y habilitar la Orden de Servicio.' }}</p>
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
                    <label>Referencia opcional <input name="referencia" placeholder="Ej.: llamada, WhatsApp, proforma firmada"></label>
                    <label>Observación <textarea name="observacion" rows="2" placeholder="Cómo confirmó el cliente o motivo de una decisión"></textarea></label>
                    <button class="btn btn-primario" type="submit">{{ $esParteDos ? 'Guardar decisiones y bloquear' : 'Aceptar, bloquear y habilitar OS' }}</button>
                </div>
            </form>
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
                <small>
                    Este documento forma parte de
                    <a href="{{ route('ordenes-servicio.show', $proforma->ordenServicio) }}"><b>{{ $proforma->ordenServicio->numero }}</b></a>.
                </small>
                <a class="btn btn-primario btn-sm" href="{{ route('ordenes-servicio.show', $proforma->ordenServicio) }}">Volver al expediente</a>
            @elseif(! $esParteDos)
                <small>La Orden de Servicio ya puede abrirse desde la acción principal de esta pantalla.</small>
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
                    <div class="pf-lkw-logo" aria-label="LKW Camiones y Buses">
                        <div class="pf-lkw-word">Lkw</div>
                        <div class="pf-lkw-caption">CAMIONES &amp; BUSES</div>
                        <div class="pf-branch">{{ strtoupper($sucursal->ciudad ?: $sucursal->nombre) }}</div>
                    </div>

                    <h2>PROFORMA DE SERVICIO</h2>

                    <div class="pf-brand-side">
                        <div class="pf-brands" aria-label="Marcas atendidas">
                            <b>MAN</b><b>VW</b><b>SCANIA</b><b>VOLVO</b>
                        </div>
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

                @if($esParteDos && ($itemsAprobadosAnteriores->isNotEmpty() || $totalAprobadoAnterior > 0))
                    <section class="pf-inherited-section">
                        <header>
                            <div>
                                <span class="pf-inherited-chip">✓ Aprobado anteriormente</span>
                                <h3>Trabajos que ya forman parte del acuerdo</h3>
                                <p>Se muestran para que el cliente vea el servicio completo. Permanecen bloqueados y no se cobran dos veces.</p>
                            </div>
                            <b>Bs. {{ number_format($totalAprobadoAnteriorNeto, 2, ',', '.') }}</b>
                        </header>
                        @if($itemsAprobadosAnteriores->isNotEmpty())
                            <div class="pf-inherited-list">
                                @foreach($itemsAprobadosAnteriores as $item)
                                    <div>
                                        <span>{{ \Illuminate\Support\Str::headline((string) data_get($item, 'tipo', 'trabajo')) }}</span>
                                        <strong>{{ data_get($item, 'descripcion', 'Trabajo aprobado') }}</strong>
                                        <small>{{ data_get($item, 'proforma_numero', data_get($item, 'origen_numero', 'Acuerdo anterior')) }}</small>
                                        <b>Bs. {{ number_format((float) data_get($item, 'total', 0), 2, ',', '.') }}</b>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </section>
                @endif

                @if($esParteDos)
                    <div class="pf-new-items-heading">
                        <span>NUEVO EN ESTA AMPLIACIÓN</span>
                        <h3>Trabajos y productos detectados durante el mantenimiento</h3>
                        <p>Solo estas filas se pueden modificar y someter a una nueva decisión del cliente.</p>
                    </div>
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
                                @include('proformas._item-row', ['tipo' => 'mano_obra', 'key' => 'mano_obra_'.$indice, 'numero' => $loop->iteration, 'item' => $item, 'placeholder' => 'Trabajo a realizar', 'costoPorUt' => $costoPorUt])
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
                                @include('proformas._item-row', ['tipo' => 'servicio_tercero', 'key' => 'servicio_tercero_'.$indice, 'numero' => $loop->iteration, 'item' => $item, 'placeholder' => 'Servicio externo', 'costoPorUt' => $costoPorUt])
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
                                        @include('proformas._item-row', ['tipo' => $tipo, 'key' => $tipo.'_'.$indice, 'numero' => $loop->iteration, 'item' => $item, 'placeholder' => $placeholder, 'costoPorUt' => $costoPorUt])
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
                        <div><b>Información interna de compras</b><span>No aparecerá en la copia para el cliente.</span></div>
                        <button type="button" class="btn btn-sec btn-sm" id="toggleInterno">Mostrar datos internos</button>
                    </div>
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
                                @include('proformas._item-row', ['tipo' => 'repuesto', 'key' => 'repuesto_'.$indice, 'numero' => $loop->iteration, 'item' => $item, 'placeholder' => 'Repuesto y plazo estimado', 'costoPorUt' => $costoPorUt])
                            @endforeach
                        </tbody>
                        <tfoot><tr><td colspan="6">Importe de Repuestos Bs</td><td><output class="pf-section-total">0.00</output></td><td colspan="5" class="pf-internal pf-cost-summary">Costo interno elegido: Bs. <output id="costoRepuestos">0.00</output></td><td class="no-print"></td></tr></tfoot>
                    </table>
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
                        <small>Referencia provisional: total aprobado ÷ costo total interno. La fórmula definitiva será confirmada por LKW antes de producción.</small>
                    </div>
                </section>

                <section class="pf-notes">
                    <label><b>Nota para el cliente</b><textarea name="nota_cliente" rows="2" @disabled($soloLectura)>{{ $valor('nota_cliente') }}</textarea></label>
                    <label class="pf-internal-note-field no-print"><b>Observaciones internas</b><textarea name="observaciones_internas" rows="2" @disabled($soloLectura)>{{ $valor('observaciones_internas') }}</textarea></label>
                </section>

                <footer class="pf-footer">
                    <p class="pf-note">{{ $valor('nota_cliente') }}</p>
                    <p class="pf-payment">FORMA DE PAGO:
                        <input name="forma_pago" value="{{ $valor('forma_pago', 'Contra entrega de la unidad') }}" @disabled($soloLectura)>
                    </p>
                    <label class="pf-validity">VALIDEZ
                        <input name="validez_dias" type="number" min="1" max="365" value="{{ $valor('validez_dias', 10) }}" @disabled($soloLectura)> DÍAS
                    </label>
                    <p>Cualquier consulta no dude en comunicarse con el Servicio Autorizado LKW Bolivia.</p>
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
</div>

@unless($soloLectura)
    @foreach(['mano_obra', 'servicio_tercero', 'insumo_lavado', 'lubricante', 'repuesto'] as $tipoPlantilla)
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
    const money = new Intl.NumberFormat('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const clientes = @json($clientesParaJs);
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
        document.getElementById('totalGeneral').textContent = money.format(previousApprovedTotal + currentTotal);
        document.getElementById('costoRepuestos').textContent = money.format(internalCost);
    }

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

    function populateVehicles(client, selectedId) {
        const selector = document.getElementById('vehiculoSelector');
        if (!selector) return;
        selector.innerHTML = '<option value="">Nuevo camión</option>';
        (client?.vehiculos ?? []).forEach(function (vehicle) {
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
        const initialClient = clientes.find(client => String(client.id) === String(document.getElementById('clienteId').value));
        populateVehicles(initialClient, document.getElementById('vehiculoId').value);

        clientSelector?.addEventListener('change', function () {
            const client = clientes.find(item => String(item.id) === this.value);
            fillClient(client);
            const onlyVehicle = client?.vehiculos?.length === 1 ? client.vehiculos[0] : null;
            fillVehicle(onlyVehicle);
            populateVehicles(client, onlyVehicle?.id);
            if (client?.es_prueba) fillDemoDocument();
            calculate();
            markChanged();
        });
        vehicleSelector?.addEventListener('change', function () {
            const client = clientes.find(item => String(item.id) === String(clientSelector.value));
            const vehicle = client?.vehiculos?.find(item => String(item.id) === this.value);
            fillVehicle(vehicle);
            markChanged();
        });
        document.getElementById('limpiarDatos')?.addEventListener('click', function () {
            clientSelector.value = '';
            populateVehicles(null, null);
            fillClient(null);
            fillVehicle(null);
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
        this.textContent = section.classList.contains('mostrar-interno') ? 'Ocultar datos internos' : 'Mostrar datos internos';
    });

    calculate();
})();
</script>
@endpush
