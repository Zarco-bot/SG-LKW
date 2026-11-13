@extends('layouts.app')
@section('titulo', $orden->numero)
@section('contenido-class', 'contenido-os')
@section('body-class', 'doc-modo')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/documento.css') }}?v={{ @filemtime(public_path('css/documento.css')) ?: '1' }}">
<link rel="stylesheet" href="{{ asset('css/ordenes-servicio.css') }}?v={{ @filemtime(public_path('css/ordenes-servicio.css')) ?: '1' }}">
@endpush

@section('content')
@php
    $claseEstado = match($orden->estado) {
        \App\Models\OrdenServicio::EN_MANTENIMIENTO => 'e-azul',
        \App\Models\OrdenServicio::LISTA_CIERRE => 'e-amar',
        \App\Models\OrdenServicio::CERRADA => 'e-verde',
        \App\Models\OrdenServicio::ANULADA => 'e-rojo',
        default => 'e-gris',
    };
    $inventario = collect($orden->inventario_recepcion ?? []);
    $etiquetasInventario = $inventarioDefinido ?? [];
    $proformaActiva = $orden->proformas
        ->where('etapa_servicio', 'parte_2')
        ->whereIn('estado', [\App\Models\Proforma::BORRADOR, \App\Models\Proforma::EN_REVISION])
        ->sortByDesc('id')
        ->first();
    $permiteAmpliaciones = $orden->etapa === 2
        && $orden->estado === \App\Models\OrdenServicio::EN_MANTENIMIENTO;
@endphp

<div class="os-migas no-print">
    <a href="{{ route('home') }}">Inicio</a> /
    <a href="{{ route('ordenes-servicio.index') }}">Órdenes de servicio</a> /
    {{ $orden->numero }}
</div>

{{--
    Las acciones de estado (iniciar mantenimiento, preparar cierre, cerrar,
    anular, volver a mantenimiento) vuelven a esta pantalla con back(). Cuando
    una regla del cierre no se cumple, Laravel devuelve la causa en $errors: sin
    este bloque el usuario veía recargarse la misma página sin explicación.
--}}
@if($errors->any())
    <div class="alerta alerta-error no-print" role="alert">
        <b>No se pudo completar la acción.</b>
        <ul class="os-error-list">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
@endif

<div class="os-cabecera">
    <div>
        <span class="os-eyebrow">EXPEDIENTE DE SERVICIO</span>
        <div class="os-titulo-linea">
            <h1>{{ $orden->nombre ?: $orden->numero }}</h1>
            <span class="estado {{ $claseEstado }}">{{ $orden->estado_label }}</span>
            @if($orden->es_prueba)<span class="os-demo-tag">DATOS DE PRUEBA</span>@endif
        </div>
        <p>{{ $orden->numero }} · {{ $orden->sucursal->nombre }} · Responsable: {{ $orden->creador->name }}</p>
    </div>
    <div class="no-print os-cabecera-acciones">
        {{-- Una sola acción principal: el sistema guía el siguiente paso. --}}
        @if($orden->etapa === 1 && $orden->proformaInicial)
            @if($orden->proformaInicial->esEditable() && auth()->user()->can('proformas.editar'))
                <a class="btn btn-primario os-cta" href="{{ route('proformas.edit', $orden->proformaInicial) }}">Continuar primera proforma</a>
            @else
                <a class="btn btn-primario os-cta" href="{{ route('proformas.show', $orden->proformaInicial) }}">Ver proforma y decisión</a>
            @endif
        @elseif($proformaActiva)
            <a class="btn btn-primario os-cta" href="{{ route('proformas.show', $proformaActiva) }}">
                {{ $proformaActiva->estado === \App\Models\Proforma::EN_REVISION ? 'Revisar con el cliente' : 'Continuar proforma adicional' }}
            </a>
        @elseif($permiteAmpliaciones)
            @can('proformas.crear')
                <form class="os-inline-form" method="POST" action="{{ route('proformas.ampliacion.crear', $orden) }}">
                    @csrf
                    <button class="btn btn-primario os-cta" type="submit">Nueva proforma adicional</button>
                </form>
            @endcan
        @endif

        {{-- Acciones de consulta y administración quedan agrupadas para no
             competir visualmente con el siguiente paso del proceso. --}}
        <details class="os-more-actions">
            <summary class="btn btn-sec">Más acciones</summary>
            <div class="os-more-menu">
                <a href="{{ route('ordenes-servicio.index') }}">Volver al listado</a>
                <a href="{{ route('ordenes-servicio.uts.index', $orden) }}">Seguimiento UT diario</a>
                <button type="button" onclick="window.print()">Imprimir resumen</button>
                @if($orden->admiteEdicion())
                    @can('ordenes_servicio.editar')
                        <a href="{{ route('ordenes-servicio.edit', $orden) }}">Editar OS en pantalla completa</a>
                    @endcan
                @endif
                @foreach($orden->cierres as $cierreHistorico)
                    <a href="{{ route('ordenes-servicio.documentos.show', [$orden, $cierreHistorico]) }}">Documento final v{{ $cierreHistorico->version }}</a>
                @endforeach
            </div>
        </details>
    </div>
</div>

<section class="os-expediente-identidad">
    <div>
        <span>CLIENTE</span>
        <strong>{{ $orden->cliente_empresa ?: $orden->cliente_nombre }}</strong>
        @if($orden->cliente_empresa)<small>{{ $orden->cliente_nombre }}</small>@endif
    </div>
    <div>
        <span>CAMIÓN</span>
        <strong>{{ $orden->vehiculo_placa ?: 'Sin placa' }}</strong>
        <small>{{ trim($orden->vehiculo_marca_serie.' '.$orden->vehiculo_modelo) ?: 'Vehículo sin descripción' }}</small>
    </div>
    <div>
        <span>ORDEN DE SERVICIO</span>
        <strong>{{ $orden->numero }}</strong>
        <small>{{ $orden->sucursal->nombre }}</small>
    </div>
    <div class="os-identidad-siguiente">
        <span>SIGUIENTE ACCIÓN</span>
        @if($orden->etapa === 1 && $orden->proformaInicial?->estado === \App\Models\Proforma::ACEPTADA)
            <strong>Iniciar mantenimiento</strong>
        @elseif($orden->etapa === 1)
            <strong>Acordar proforma inicial</strong>
        @elseif($proformaActiva)
            <strong>{{ $proformaActiva->estado === \App\Models\Proforma::EN_REVISION ? 'Decisión del cliente' : 'Completar ampliación' }}</strong>
            <small>{{ $proformaActiva->numero }}</small>
        @elseif($permiteAmpliaciones)
            <strong>Continuar mantenimiento</strong>
        @else
            <strong>{{ $orden->estado_label }}</strong>
        @endif
    </div>
</section>

@if($orden->es_prueba)
    <div class="os-demo-aviso">
        <div class="os-demo-icono">P</div>
        <div>
            <b>Esta orden está preparada para probar el recorrido.</b>
            <span>No pertenece a un cliente real.</span>
        </div>
    </div>
@endif

<div class="os-flujo" aria-label="Estado del proceso de servicio">
    <div class="{{ $orden->etapa === 1 ? 'activo' : 'completo' }}">
        <b>1</b>
        <span><strong>Proforma inicial</strong></span>
    </div>
    <div class="{{ $orden->etapa === 2 ? 'activo' : ($orden->etapa > 2 ? 'completo' : '') }}">
        <b>2</b>
        <span><strong>Trabajo y OS</strong></span>
    </div>
    <div class="{{ $orden->etapa >= 3 ? 'activo' : '' }}">
        <b>3</b>
        <span><strong>Cierre</strong></span>
    </div>
</div>

@if($orden->etapa === 1 && $orden->estado !== \App\Models\OrdenServicio::ANULADA)
    <section class="os-panel no-print">
        <header>
            <div>
                <h2>Acuerdo inicial con el cliente</h2>
                <p>{{ $orden->proformaInicial?->numero }} · {{ $orden->proformaInicial?->estado_label }}</p>
            </div>
            @if($orden->proformaInicial)
                @if($orden->proformaInicial->esEditable() && auth()->user()->can('proformas.editar'))
                    <a class="btn btn-primario" href="{{ route('proformas.edit', $orden->proformaInicial) }}">Continuar primera proforma</a>
                @else
                    <a class="btn btn-sec" href="{{ route('proformas.show', $orden->proformaInicial) }}">Ver proforma y decisión</a>
                @endif
            @endif
        </header>
        @if($orden->proformaInicial?->estado === \App\Models\Proforma::RECHAZADA)
            <p>El cliente rechazó el servicio. La anulación de la OS debe registrarla el perfil autorizado.</p>
        @elseif($orden->proformaInicial?->estado !== \App\Models\Proforma::ACEPTADA)
            <p>Primero registra el acuerdo con el cliente. El mantenimiento se habilita con su aceptación.</p>
        @endif
    </section>
    <details class="os-panel no-print">
        <summary>Ver o completar los datos de la Orden de Servicio</summary>
@endif

<div class="os-resumen">
    <div><span>Fecha de recepción</span><b>{{ $orden->fecha_recepcion?->format('d/m/Y') ?: 'Sin recepción' }} {{ substr((string) $orden->hora_recepcion, 0, 5) }}</b></div>
    <div><span>Entrega estimada</span><b>{{ $orden->fecha_estimada_entrega?->format('d/m/Y') ?: 'Por definir' }} {{ substr((string) $orden->hora_estimada_entrega, 0, 5) }}</b></div>
    <div><span>Total aprobado</span><b>Bs. {{ number_format($totalAprobado, 2, ',', '.') }}</b></div>
    <div><span>Pendiente del cliente</span><b>Bs. {{ number_format($totalPendiente, 2, ',', '.') }}</b></div>
    <div class="interno">
        <span>Ratio interno</span>
        <b>{{ $resumenCierre['indicador'] !== null ? number_format($resumenCierre['indicador'], 2, ',', '.') : 'Pendiente' }}</b>
        <small>
            @if($resumenCierre['indicador'] === null)
                Falta registrar el costo total interno
            @else
                Mínimo {{ number_format((float) $resumenCierre['umbral'], 2, ',', '.') }}
            @endif
        </small>
    </div>
</div>

{{-- La Orden de Servicio, con sus dos caras.
     Si el estado lo permite y tienes el permiso, se rellena aquí mismo: no hay
     que ir a otra pantalla para escribir sobre el documento. --}}
@php
    $puedeRellenar = $orden->admiteEdicion() && auth()->user()->can('ordenes_servicio.editar');
@endphp

@if($puedeRellenar)
    {{-- enctype: sin esto las fotografías del estado físico no llegan al servidor. --}}
    <form id="ordenServicioForm" method="POST" enctype="multipart/form-data"
          action="{{ route('ordenes-servicio.update', $orden) }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="lock_version" value="{{ $orden->lock_version }}">
        @include('ordenes-servicio._hoja', [
            'orden' => $orden,
            'inventarioDefinido' => $etiquetasInventario,
            'ultimaAceptada' => $ultimaAceptada,
            'editable' => true,
        ])
    </form>

    <div class="doc-barra no-print">
        <span class="doc-total">
            Total aprobado
            <b>Bs. {{ number_format($totalAprobado, 2, ',', '.') }}</b>
        </span>
        <span class="doc-sep"></span>
        <span class="doc-dato">
            Ratio interno
            <b>{{ $resumenCierre['indicador'] !== null ? number_format($resumenCierre['indicador'], 2, ',', '.') : 'sin costo' }}</b>
        </span>
        <span class="doc-acciones">
            <button class="btn btn-primario" form="ordenServicioForm" type="submit">Guardar Orden de Servicio</button>
        </span>
    </div>
@else
    @include('ordenes-servicio._hoja', [
        'orden' => $orden,
        'inventarioDefinido' => $etiquetasInventario,
        'ultimaAceptada' => $ultimaAceptada,
        'editable' => false,
    ])
@endif

{{-- Debajo de la hoja: la última proforma aprobada, con lo aceptado en verde,
     y el acceso para ampliarla. --}}
@if($orden->etapa === 1 && $orden->estado !== \App\Models\OrdenServicio::ANULADA)
    </details>
@endif
<section class="os-panel os-proforma-base">
    <header>
        <div>
            <h2>Proforma vigente</h2>
            <p>
                @if($ultimaAceptada)
                    {{ $ultimaAceptada->numero }} · aceptada
                    {{ $ultimaAceptada->aceptada_at?->format('d/m/Y H:i') }}
                @else
                    Sin proforma aceptada
                @endif
            </p>
        </div>
        <div class="os-historial-header">
            @if($ultimaAceptada)
                <a class="btn btn-sec btn-sm" href="{{ route('proformas.show', $ultimaAceptada) }}">Abrir documento</a>
            @endif
            @if($permiteAmpliaciones)
                @if($proformaActiva)
                    <a class="btn btn-primario btn-sm" href="{{ route('proformas.show', $proformaActiva) }}">
                        {{ $proformaActiva->estado === \App\Models\Proforma::EN_REVISION ? 'Revisar con el cliente' : 'Continuar ampliación' }}
                    </a>
                @else
                    @can('proformas.crear')
                        <form class="os-inline-form no-print" method="POST" action="{{ route('proformas.ampliacion.crear', $orden) }}">
                            @csrf
                            <button class="btn btn-primario btn-sm" type="submit">+ Nueva proforma adicional</button>
                        </form>
                    @endcan
                @endif
            @endif
        </div>
    </header>
    <div class="tabla-wrap">
        <table class="tabla os-tabla-proforma">
            <thead>
                <tr>
                    <th>Origen</th>
                    <th>Tipo</th>
                    <th>Detalle</th>
                    <th>Decisión</th>
                    <th class="num">Total</th>
                </tr>
            </thead>
            <tbody>
                @forelse($ultimaAceptada?->items?->where('decision_cliente', 'aceptado') ?? collect() as $item)
                    <tr class="os-fila-aceptada">
                        <td>{{ $ultimaAceptada->numero }}</td>
                        <td>{{ \Illuminate\Support\Str::headline($item->tipo) }}</td>
                        <td>{{ $item->descripcion }}</td>
                        <td><span class="os-marca-aceptado">Aprobado</span></td>
                        <td class="num">Bs. {{ number_format((float) $item->total, 2, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="vacio">Todavía no hay trabajos aprobados.</td></tr>
                @endforelse
                @if($proformaActiva)
                    @foreach($proformaActiva->items->where('es_heredado', false) as $item)
                        <tr class="os-pendiente">
                            <td>{{ $proformaActiva->numero }}</td>
                            <td>{{ \Illuminate\Support\Str::headline($item->tipo) }}</td>
                            <td>{{ $item->descripcion }}</td>
                            <td>Pendiente del cliente</td>
                            <td class="num">Bs. {{ number_format((float) $item->total, 2, ',', '.') }}</td>
                        </tr>
                    @endforeach
                @endif
            </tbody>
        </table>
    </div>
</section>

{{-- Diagnóstico y recomendaciones viven dentro de la hoja; aquí ya no se repiten. --}}

<section class="os-cierre">
    <div>
        <span>PARTE {{ $orden->estado === \App\Models\OrdenServicio::ABIERTA ? '1 → 2' : '3' }}</span>
        @if($orden->estado === \App\Models\OrdenServicio::ABIERTA)
            <h2>Iniciar el mantenimiento</h2>
            @if($orden->proformaInicial?->estado !== \App\Models\Proforma::ACEPTADA)
                <p>Pendiente de aceptación de la proforma inicial.</p>
            @endif
        @elseif($orden->estado === \App\Models\OrdenServicio::EN_MANTENIMIENTO)
            <h2>Preparar el cierre</h2>
            <div class="os-cierre-info">
                <span>Último total aceptado: Bs. {{ number_format($resumenCierre['total'], 2, ',', '.') }}</span>
                <span>Indicador: {{ $resumenCierre['indicador'] !== null ? number_format($resumenCierre['indicador'], 2, ',', '.') : 'pendiente de costo interno' }}</span>
            </div>
        @elseif($orden->estado === \App\Models\OrdenServicio::LISTA_CIERRE)
            <h2>OS lista para cierre</h2>
            <p>
                Proforma final {{ $orden->proformaFinal?->numero }} ·
                total Bs. {{ number_format((float) $orden->total_final, 2, ',', '.') }} ·
                indicador {{ number_format((float) $orden->indicador_beneficio, 2, ',', '.') }}
                / mínimo {{ number_format((float) $orden->umbral_beneficio_cierre, 2, ',', '.') }}.
            </p>
        @elseif($orden->estado === \App\Models\OrdenServicio::CERRADA)
            <h2>Documento final generado</h2>
        @else
            <h2>Orden de Servicio anulada</h2>
            <p>{{ $orden->motivo_anulacion }}</p>
        @endif
    </div>
    <div class="os-cierre-acciones no-print">
        @if($orden->estado === \App\Models\OrdenServicio::ABIERTA && $orden->proformaInicial?->estado === \App\Models\Proforma::ACEPTADA)
            @can('ordenes_servicio.editar')
                <form method="POST" action="{{ route('ordenes-servicio.iniciar-mantenimiento', $orden) }}">
                    @csrf
                    <button class="btn btn-primario" type="submit">Iniciar mantenimiento</button>
                </form>
            @endcan
        @elseif($orden->estado === \App\Models\OrdenServicio::EN_MANTENIMIENTO)
            @can('ordenes_servicio.editar')
                <a class="btn btn-sec" href="{{ route('ordenes-servicio.edit', $orden) }}">Completar datos</a>
            @endcan
            @can('ordenes_servicio.cerrar')
                <form method="POST" action="{{ route('ordenes-servicio.preparar-cierre', $orden) }}">
                    @csrf
                    <button class="btn btn-primario" type="submit">Preparar cierre</button>
                </form>
            @endcan
        @elseif($orden->estado === \App\Models\OrdenServicio::LISTA_CIERRE)
            @if($resumenCierre['cumple'] || $aprobacionAprobada)
                @can('ordenes_servicio.cerrar')
                    <form method="POST" action="{{ route('ordenes-servicio.cerrar', $orden) }}" onsubmit="return confirm('¿Cerrar la OS y generar el documento final?')">
                        @csrf
                        <button class="btn btn-primario" type="submit">Cerrar y generar documento</button>
                    </form>
                @endcan
            @endif
            @can('ordenes_servicio.reabrir')
                <details>
                    <summary class="btn btn-sec">Volver a mantenimiento</summary>
                    <form class="os-solicitud" method="POST" action="{{ route('ordenes-servicio.volver-mantenimiento', $orden) }}">
                        @csrf
                        <label>Motivo <textarea class="control" name="motivo" rows="2" required minlength="5"></textarea></label>
                        <button class="btn btn-sec" type="submit">Confirmar</button>
                    </form>
                </details>
            @endcan
        @elseif($orden->estado === \App\Models\OrdenServicio::CERRADA && $ultimoCierre)
            <a class="btn btn-primario" href="{{ route('ordenes-servicio.documentos.show', [$orden, $ultimoCierre]) }}">Ver documento final</a>
            @can('ordenes_servicio.reabrir')
                <details>
                    <summary class="btn btn-sec">Reabrir por corrección</summary>
                    <form class="os-solicitud" method="POST" action="{{ route('ordenes-servicio.volver-mantenimiento', $orden) }}">
                        @csrf
                        <label>Motivo <textarea class="control" name="motivo" rows="2" required minlength="5"></textarea></label>
                        <button class="btn btn-sec" type="submit">Reabrir OS</button>
                    </form>
                </details>
            @endcan
        @endif
    </div>
</section>

@if(in_array($orden->estado, [\App\Models\OrdenServicio::ABIERTA, \App\Models\OrdenServicio::EN_MANTENIMIENTO], true))
    @can('ordenes_servicio.anular')
        <details class="os-panel os-optional-block no-print">
            <summary>Anular esta Orden de Servicio</summary>
            <form class="os-solicitud" method="POST" action="{{ route('ordenes-servicio.anular', $orden) }}">
                @csrf
                <label>Motivo <textarea class="control" name="motivo" rows="2" required minlength="5"></textarea></label>
                <button class="btn btn-peligro" type="submit">Anular OS</button>
            </form>
        </details>
    @endcan
@endif

@if(
    $orden->estado === \App\Models\OrdenServicio::LISTA_CIERRE
    && ! $resumenCierre['cumple']
)
    <section class="alerta alerta-aviso os-ratio-alert no-print">
        <b>El indicador está por debajo del mínimo.</b>

        @if($aprobacionPendiente)
            <div class="os-solicitud">
                <b>Solicitud pendiente #{{ $aprobacionPendiente->id }}</b>
                <p>{{ $aprobacionPendiente->motivo }}</p>
                <small>Solicitada por {{ $aprobacionPendiente->solicitante?->name }}</small>
                @can('ordenes_servicio.aprobar_excepcion_ratio')
                    <form method="POST" action="{{ route('ordenes-servicio.excepcion-ratio.resolver', [$orden, $aprobacionPendiente]) }}">
                        @csrf
                        <label>Observación <textarea class="control" name="observacion" rows="2"></textarea></label>
                        <button class="btn btn-primario" name="decision" value="{{ \App\Models\OrdenServicioAprobacionRatio::APROBADA }}" type="submit">Aprobar excepción</button>
                        <button class="btn btn-peligro" name="decision" value="{{ \App\Models\OrdenServicioAprobacionRatio::RECHAZADA }}" type="submit">Rechazar</button>
                    </form>
                @endcan
            </div>
        @elseif($aprobacionAprobada)
            <div class="alerta alerta-ok os-ratio-alert">
                Excepción aprobada por {{ $aprobacionAprobada->resolutor?->name }}.
            </div>
        @else
            @can('ordenes_servicio.cerrar')
                <form class="os-solicitud" method="POST" action="{{ route('ordenes-servicio.excepcion-ratio.solicitar', $orden) }}">
                    @csrf
                    <label>Justificación para Gerencia <textarea class="control" name="motivo" rows="3" required minlength="10"></textarea></label>
                    <button class="btn btn-sec" type="submit">Solicitar aprobación</button>
                </form>
            @endcan
        @endif
    </section>
@endif
@endsection
