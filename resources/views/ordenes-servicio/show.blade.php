@extends('layouts.app')
@section('titulo', $orden->numero)
@section('contenido-class', 'contenido-os')

@push('styles')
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
        <a class="btn btn-sec" href="{{ route('ordenes-servicio.index') }}">Volver al listado</a>
        <button class="btn btn-sec" type="button" onclick="window.print()">Imprimir resumen</button>
        @if($orden->admiteEdicion())
            @can('ordenes_servicio.editar')
                <a class="btn btn-sec" href="{{ route('ordenes-servicio.edit', $orden) }}">Editar OS</a>
            @endcan
        @endif
        @foreach($orden->cierres as $cierreHistorico)
            <a class="btn btn-sec" href="{{ route('ordenes-servicio.documentos.show', [$orden, $cierreHistorico]) }}">
                Documento final v{{ $cierreHistorico->version }}
            </a>
        @endforeach
        @if($permiteAmpliaciones)
            @if($proformaActiva)
                <a class="btn btn-primario os-cta" href="{{ route('proformas.show', $proformaActiva) }}">
                    {{ $proformaActiva->estado === \App\Models\Proforma::EN_REVISION ? 'Revisar con el cliente' : 'Continuar proforma adicional' }}
                </a>
            @else
                @can('proformas.crear')
                    <form class="os-inline-form" method="POST" action="{{ route('proformas.ampliacion.crear', $orden) }}">
                        @csrf
                        <button class="btn btn-primario os-cta" type="submit">+ Nueva proforma adicional</button>
                    </form>
                @endcan
            @endif
        @endif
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
        @if($proformaActiva)
            <strong>{{ $proformaActiva->estado === \App\Models\Proforma::EN_REVISION ? 'Decisión del cliente' : 'Completar ampliación' }}</strong>
            <small>{{ $proformaActiva->numero }}</small>
        @elseif($permiteAmpliaciones)
            <strong>Continuar mantenimiento</strong>
            <small>Registra una ampliación solo si aparece trabajo nuevo</small>
        @else
            <strong>{{ $orden->estado_label }}</strong>
            <small>Sin acciones de ampliación pendientes</small>
        @endif
    </div>
</section>

@if($orden->es_prueba)
    <div class="os-demo-aviso">
        <div class="os-demo-icono">P</div>
        <div>
            <b>Esta orden está preparada para probar el recorrido.</b>
            <span>No pertenece a un cliente real. Puedes abrir la proforma adicional pendiente, registrar su aceptación y volver aquí para comprobar cómo cambia el acumulado.</span>
        </div>
    </div>
@endif

<div class="os-flujo" aria-label="Estado del proceso de servicio">
    <div class="completo">
        <b>1</b>
        <span><strong>Proforma inicial</strong><small>Aceptada por el cliente</small></span>
    </div>
    <div class="{{ $orden->etapa === 2 ? 'activo' : ($orden->etapa > 2 ? 'completo' : '') }}">
        <b>2</b>
        <span><strong>Trabajo y OS</strong><small>Diagnóstico, mantenimiento y ampliaciones</small></span>
    </div>
    <div class="{{ $orden->etapa >= 3 ? 'activo' : '' }}">
        <b>3</b>
        <span><strong>Cierre</strong><small>Consolidación para facturación</small></span>
    </div>
</div>

<div class="os-resumen">
    <div><span>Fecha de recepción</span><b>{{ $orden->fecha_recepcion->format('d/m/Y') }} {{ substr((string) $orden->hora_recepcion, 0, 5) }}</b></div>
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

<div class="os-dos-columnas">
    <section class="os-panel">
        <header><h2>Cliente</h2></header>
        <dl class="os-datos">
            <div><dt>Empresa</dt><dd>{{ $orden->cliente_empresa ?: '—' }}</dd></div>
            <div><dt>Contacto</dt><dd>{{ $orden->cliente_nombre }}</dd></div>
            <div><dt>NIT</dt><dd>{{ $orden->cliente_nit ?: '—' }}</dd></div>
            <div><dt>Celular</dt><dd>{{ $orden->cliente_celular ?: '—' }}</dd></div>
            <div class="ancho"><dt>Dirección</dt><dd>{{ $orden->cliente_direccion ?: '—' }}</dd></div>
        </dl>
    </section>

    <section class="os-panel">
        <header><h2>Camión e implemento</h2></header>
        <dl class="os-datos">
            <div><dt>Vehículo</dt><dd>{{ trim($orden->vehiculo_marca_serie.' '.$orden->vehiculo_modelo) ?: '—' }}</dd></div>
            <div><dt>Placa</dt><dd>{{ $orden->vehiculo_placa ?: '—' }}</dd></div>
            <div><dt>Chasis</dt><dd>{{ $orden->vehiculo_chasis ?: '—' }}</dd></div>
            <div><dt>Kilometraje</dt><dd>{{ $orden->vehiculo_kilometraje ? number_format($orden->vehiculo_kilometraje, 0, ',', '.').' km' : '—' }}</dd></div>
            <div class="ancho"><dt>Implemento</dt><dd>{{ trim($orden->implemento_descripcion.' '.$orden->implemento_marca.' '.$orden->implemento_modelo) ?: '—' }}</dd></div>
        </dl>
    </section>
</div>

<section class="os-panel">
    <header>
        <div>
            <h2>Recepción de la unidad</h2>
            <p>Información propia de la Orden de Servicio</p>
        </div>
    </header>
    <div class="os-recepcion">
        <dl class="os-datos">
            <div><dt>Orden del cliente</dt><dd>{{ $orden->numero_orden_cliente ?: '—' }}</dd></div>
            <div><dt>Código de cliente</dt><dd>{{ $orden->codigo_cliente ?: '—' }}</dd></div>
            <div><dt>Llaves recibidas</dt><dd>{{ $orden->cantidad_llaves }}</dd></div>
            <div><dt>Combustible</dt><dd>{{ $orden->nivel_combustible !== null ? number_format((float) $orden->nivel_combustible, 0).' %' : '—' }}</dd></div>
            <div class="ancho"><dt>Observaciones</dt><dd>{{ $orden->observaciones_recepcion ?: 'Sin observaciones.' }}</dd></div>
        </dl>
        <div>
            <div class="os-subtitulo">Inventario rápido</div>
            <div class="os-inventario">
                @foreach($etiquetasInventario as $clave => $etiqueta)
                    <span class="{{ $inventario->get($clave) ? 'presente' : 'ausente' }}">
                        {{ $inventario->get($clave) ? '✓' : '—' }} {{ $etiqueta }}
                    </span>
                @endforeach
            </div>
        </div>
    </div>
</section>

<section class="os-panel">
    <header>
        <div>
            <h2>Historial del expediente</h2>
            <p>Cada acuerdo queda en orden. Los importes heredados se muestran en documentos posteriores, pero no vuelven a sumarse.</p>
        </div>
        <div class="os-historial-header">
            <span class="contador">{{ $orden->proformas->count() }}</span>
            @if($permiteAmpliaciones && ! $proformaActiva)
                @can('proformas.crear')
                    <form class="os-inline-form no-print" method="POST" action="{{ route('proformas.ampliacion.crear', $orden) }}">
                        @csrf
                        <button class="btn btn-primario btn-sm" type="submit">+ Nueva proforma adicional</button>
                    </form>
                @endcan
            @endif
        </div>
    </header>
    <div class="os-timeline">
        @foreach($orden->proformas->sortBy(fn ($proforma) => sprintf('%08d-%08d', (int) $proforma->revision, (int) $proforma->id)) as $proforma)
            @php
                $esInicial = (int) $proforma->id === (int) $orden->proforma_inicial_id;
                $esPendiente = in_array($proforma->estado, [\App\Models\Proforma::BORRADOR, \App\Models\Proforma::EN_REVISION], true);
            @endphp
            <article class="os-timeline-item {{ $esPendiente ? 'pendiente' : 'completo' }}">
                <div class="os-timeline-marker">{{ $esPendiente ? '!' : '✓' }}</div>
                <div class="os-timeline-body">
                    <div class="os-timeline-title">
                        <div>
                            <span>{{ $esInicial ? 'PARTE 1 · PROFORMA INICIAL' : 'PARTE 2 · AMPLIACIÓN '.max(1, (int) $proforma->revision - 1) }}</span>
                            <h3>{{ $proforma->numero }}</h3>
                        </div>
                        <span class="estado estado-{{ $proforma->estado }}">{{ $proforma->estado_label }}</span>
                    </div>
                    <div class="os-timeline-meta">
                        <span>{{ $proforma->items->count() }} trabajo(s) o producto(s)</span>
                        @if($proforma->aceptada_at)
                            <span>Aceptada {{ $proforma->aceptada_at->format('d/m/Y H:i') }}</span>
                        @else
                            <span>Actualizada {{ $proforma->updated_at->format('d/m/Y H:i') }}</span>
                        @endif
                        @if($proforma->es_prueba)<span class="os-demo-tag mini">PRUEBA</span>@endif
                    </div>
                </div>
                <div class="os-timeline-total">
                    <span>{{ $esInicial ? 'Importe inicial' : 'Total acumulado' }}</span>
                    <b>Bs. {{ number_format((float) $proforma->total, 2, ',', '.') }}</b>
                </div>
                <a class="btn {{ $proforma->estado === \App\Models\Proforma::EN_REVISION ? 'btn-primario' : 'btn-sec' }} btn-sm"
                   href="{{ route('proformas.show', $proforma) }}">
                    {{ $proforma->estado === \App\Models\Proforma::EN_REVISION ? 'Revisar con cliente' : ($proforma->estado === \App\Models\Proforma::BORRADOR ? 'Continuar' : 'Abrir documento') }}
                </a>
            </article>
        @endforeach
    </div>
</section>

<section class="os-panel">
    <header>
        <div>
            <h2>Trabajos y productos acumulados</h2>
            <p>Vista operativa de lo aprobado y de lo que todavía espera decisión.</p>
        </div>
    </header>
    <div class="tabla-wrap">
        <table class="tabla">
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
                    <tr>
                        <td>{{ $ultimaAceptada->numero }}</td>
                        <td>{{ \Illuminate\Support\Str::headline($item->tipo) }}</td>
                        <td>{{ $item->descripcion }}</td>
                        <td>Aceptado</td>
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

<div class="os-dos-columnas">
    <section class="os-panel">
        <header><h2>Diagnóstico actual</h2></header>
        <div class="os-texto">{{ $orden->diagnostico_actual ?: 'Pendiente de registrar.' }}</div>
    </section>
    <section class="os-panel">
        <header><h2>Recomendaciones</h2></header>
        <div class="os-texto">{{ $orden->recomendaciones ?: 'Sin recomendaciones registradas.' }}</div>
    </section>
</div>

<section class="os-cierre">
    <div>
        <span>PARTE 3</span>
        @if($orden->estado === \App\Models\OrdenServicio::ABIERTA)
            <h2>Iniciar el mantenimiento</h2>
            <p>Confirma el ingreso de la unidad para comenzar el trabajo y habilitar ampliaciones.</p>
        @elseif($orden->estado === \App\Models\OrdenServicio::EN_MANTENIMIENTO)
            <h2>Preparar el cierre</h2>
            <p>Antes de continuar, completa la OS y termina cualquier proforma que siga como borrador o en revisión.</p>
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
            <p>La OS está cerrada y lista para que el proceso de facturación continúe fuera de esta fase.</p>
        @else
            <h2>Orden de Servicio anulada</h2>
            <p>{{ $orden->motivo_anulacion }}</p>
        @endif
    </div>
    <div class="os-cierre-acciones no-print">
        @if($orden->estado === \App\Models\OrdenServicio::ABIERTA)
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
        <p>El jefe de taller no puede autorizar esta excepción. Debe quedar aprobada por el Gerente General antes del cierre.</p>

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
