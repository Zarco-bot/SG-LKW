@extends('layouts.app')
@section('titulo', 'Documento final '.$orden->numero)
@section('contenido-class', 'contenido-os')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/ordenes-servicio.css') }}?v={{ @filemtime(public_path('css/ordenes-servicio.css')) ?: '1' }}">
@endpush

@php
    $fecha = fn (?string $valor) => $valor
        ? \Illuminate\Support\Carbon::parse($valor)->format('d/m/Y')
        : '—';
    $hora = fn (mixed $valor) => $valor ? substr((string) $valor, 0, 5) : '—';
    $items = collect(data_get($documento, 'servicio.items', []));
    $inventarioPresente = collect(data_get($documento, 'recepcion.inventario', []))
        ->where('presente', true);
    $formaContacto = config(
        'orden_servicio.formas_contacto.'.data_get($documento, 'orden.forma_contacto_cliente'),
        data_get($documento, 'orden.forma_contacto_cliente')
    );
    $tieneEntrega = collect(data_get($documento, 'entrega', []))
        ->except(['conformidad_cliente'])
        ->filter(fn (mixed $valor) => $valor !== null && $valor !== '')
        ->isNotEmpty()
        || (bool) data_get($documento, 'entrega.conformidad_cliente');
@endphp

@section('content')
<div class="os-doc-toolbar no-print">
    <a class="btn btn-sec" href="{{ route('ordenes-servicio.show', $orden) }}">Volver al expediente</a>
    <span>Versión {{ $cierre->version }} · documento histórico inmutable</span>
    <button class="btn btn-primario" type="button" onclick="window.print()">Imprimir / Guardar PDF</button>
</div>

<article class="os-documento">
    <header class="os-doc-header">
        <div class="os-doc-brand">
            <strong>LKW</strong>
            <span>CAMIONES & BUSES</span>
            <small>{{ data_get($documento, 'orden.sucursal') }}</small>
        </div>
        <div>
            <h1>ORDEN DE SERVICIO</h1>
            <p>Documento final del servicio</p>
        </div>
        <dl>
            <div><dt>N.º OS</dt><dd>{{ data_get($documento, 'orden.numero') }}</dd></div>
            <div><dt>Fecha cierre</dt><dd>{{ $fecha(data_get($documento, 'cierre.cerrada_at')) }}</dd></div>
            <div><dt>Estado</dt><dd>LISTA PARA FACTURACIÓN</dd></div>
        </dl>
    </header>

    <section class="os-doc-grid cuatro">
        <div><span>Cliente</span><b>{{ data_get($documento, 'cliente.nombre') ?: '—' }}</b></div>
        <div><span>Empresa</span><b>{{ data_get($documento, 'cliente.empresa') ?: '—' }}</b></div>
        <div><span>NIT</span><b>{{ data_get($documento, 'cliente.nit') ?: '—' }}</b></div>
        <div><span>Código cliente</span><b>{{ data_get($documento, 'orden.codigo_cliente') ?: '—' }}</b></div>
        <div><span>Persona de contacto</span><b>{{ data_get($documento, 'cliente.contacto') ?: '—' }}</b></div>
        <div><span>Celular / teléfono</span><b>{{ data_get($documento, 'cliente.celular') ?: data_get($documento, 'cliente.telefono') ?: '—' }}</b></div>
        <div><span>Correo</span><b>{{ data_get($documento, 'cliente.email') ?: '—' }}</b></div>
        <div><span>N.º pedido / orden cliente</span><b>{{ data_get($documento, 'orden.numero_orden_cliente') ?: '—' }}</b></div>
        <div><span>Forma de contacto</span><b>{{ $formaContacto ?: '—' }}</b></div>
        <div class="doble"><span>Dirección</span><b>{{ data_get($documento, 'cliente.direccion') ?: '—' }}</b></div>
    </section>

    <div class="os-doc-columns">
        <section>
            <h2>DATOS DEL CAMIÓN</h2>
            <dl class="os-doc-data">
                <div><dt>Marca / serie</dt><dd>{{ data_get($documento, 'vehiculo.marca_serie') ?: '—' }}</dd></div>
                <div><dt>Modelo</dt><dd>{{ data_get($documento, 'vehiculo.modelo') ?: '—' }}</dd></div>
                <div><dt>Año</dt><dd>{{ data_get($documento, 'vehiculo.anio') ?: '—' }}</dd></div>
                <div><dt>Color</dt><dd>{{ data_get($documento, 'vehiculo.color') ?: '—' }}</dd></div>
                <div><dt>Motor</dt><dd>{{ data_get($documento, 'vehiculo.motor') ?: '—' }}</dd></div>
                <div><dt>Chasis / VIN</dt><dd>{{ data_get($documento, 'vehiculo.chasis') ?: '—' }}</dd></div>
                <div><dt>Placa</dt><dd>{{ data_get($documento, 'vehiculo.placa') ?: '—' }}</dd></div>
                <div><dt>Km / horas</dt><dd>{{ data_get($documento, 'vehiculo.kilometraje') ?: '—' }} / {{ data_get($documento, 'vehiculo.horas') ?: '—' }}</dd></div>
                @if(data_get($documento, 'vehiculo.cilindrada_cc'))
                    <div><dt>Cilindrada</dt><dd>{{ data_get($documento, 'vehiculo.cilindrada_cc') }} cc</dd></div>
                @endif
                @if(data_get($documento, 'vehiculo.numero_empresa'))
                    <div><dt>N.º interno empresa</dt><dd>{{ data_get($documento, 'vehiculo.numero_empresa') }}</dd></div>
                @endif
                @if(data_get($documento, 'vehiculo.procedencia'))
                    <div><dt>Procedencia</dt><dd>{{ data_get($documento, 'vehiculo.procedencia') }}</dd></div>
                @endif
            </dl>
        </section>
        <section>
            <h2>DATOS DEL IMPLEMENTO</h2>
            <dl class="os-doc-data">
                <div><dt>Descripción</dt><dd>{{ data_get($documento, 'implemento.descripcion') ?: '—' }}</dd></div>
                <div><dt>Marca</dt><dd>{{ data_get($documento, 'implemento.marca') ?: '—' }}</dd></div>
                <div><dt>Modelo</dt><dd>{{ data_get($documento, 'implemento.modelo') ?: '—' }}</dd></div>
                <div><dt>Año</dt><dd>{{ data_get($documento, 'implemento.anio') ?: '—' }}</dd></div>
                <div><dt>Color</dt><dd>{{ data_get($documento, 'implemento.color') ?: '—' }}</dd></div>
                <div><dt>Chasis / VIN</dt><dd>{{ data_get($documento, 'implemento.chasis') ?: '—' }}</dd></div>
                @if(data_get($documento, 'implemento.numero_empresa'))
                    <div><dt>N.º interno empresa</dt><dd>{{ data_get($documento, 'implemento.numero_empresa') }}</dd></div>
                @endif
                @if(data_get($documento, 'implemento.procedencia'))
                    <div><dt>Procedencia</dt><dd>{{ data_get($documento, 'implemento.procedencia') }}</dd></div>
                @endif
            </dl>
        </section>
    </div>

    <section class="os-doc-grid cuatro os-doc-reception">
        <div><span>Ingreso coordinado</span><b>{{ $fecha(data_get($documento, 'orden.fecha_ingreso_coordinada')) }} {{ $hora(data_get($documento, 'orden.hora_ingreso_coordinada')) }}</b></div>
        <div><span>Recepción real</span><b>{{ $fecha(data_get($documento, 'orden.fecha_recepcion')) }} {{ $hora(data_get($documento, 'orden.hora_recepcion')) }}</b></div>
        <div><span>Llaves recibidas</span><b>{{ data_get($documento, 'recepcion.cantidad_llaves', 0) }}</b></div>
        <div><span>Combustible</span><b>{{ data_get($documento, 'recepcion.nivel_combustible') !== null ? data_get($documento, 'recepcion.nivel_combustible').' %' : '—' }}</b></div>
        <div class="cuadruple"><span>Inventario presente</span><b>{{ $inventarioPresente->pluck('etiqueta')->join(', ') ?: 'Sin elementos marcados' }}</b></div>
        <div class="cuadruple"><span>Observaciones de recepción</span><b>{{ data_get($documento, 'recepcion.observaciones') ?: 'Sin observaciones' }}</b></div>
    </section>

    <section class="os-doc-service">
        <h2>TRABAJOS Y PRODUCTOS APROBADOS</h2>
        <table>
            <thead>
                <tr><th>N.º</th><th>Tipo</th><th>Descripción</th><th>Cant. / UT</th><th>Código</th><th>Bs. C/U</th><th>Bs. total</th></tr>
            </thead>
            <tbody>
                @foreach($items as $item)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td>{{ \Illuminate\Support\Str::headline(data_get($item, 'tipo')) }}</td>
                        <td>{{ data_get($item, 'descripcion') }}</td>
                        <td>{{ data_get($item, 'tipo') === 'mano_obra' ? data_get($item, 'ut') : data_get($item, 'cantidad').' '.data_get($item, 'unidad') }}</td>
                        <td>{{ data_get($item, 'codigo_lkw') ?: data_get($item, 'codigo_vw') ?: '—' }}</td>
                        <td class="num">{{ number_format((float) data_get($item, 'precio_unitario'), 2, ',', '.') }}</td>
                        <td class="num">{{ number_format((float) data_get($item, 'total'), 2, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr><td colspan="5"></td><th>Descuento</th><td class="num">Bs. {{ number_format((float) data_get($documento, 'proforma_final.descuento'), 2, ',', '.') }}</td></tr>
                <tr><td colspan="5"></td><th>TOTAL</th><td class="num">Bs. {{ number_format((float) data_get($documento, 'proforma_final.total'), 2, ',', '.') }}</td></tr>
            </tfoot>
        </table>
    </section>

    <div class="os-doc-columns">
        @foreach(['antecedentes' => 'ANTECEDENTES', 'diagnostico' => 'DIAGNÓSTICO / RESUMEN', 'acciones' => 'ACCIONES REALIZADAS', 'conclusiones' => 'CONCLUSIONES', 'recomendaciones' => 'RECOMENDACIONES', 'repuestos_utilizados' => 'REPUESTOS USADOS O ENTREGADOS'] as $claveInforme => $tituloInforme)
            @if(data_get($documento, 'servicio.'.$claveInforme))
                <section><h2>{{ $tituloInforme }}</h2><p style="white-space:pre-line">{{ data_get($documento, 'servicio.'.$claveInforme) }}</p></section>
            @endif
        @endforeach
    </div>

    @foreach((array) data_get($documento, 'servicio.bloques', []) as $bloque)
        <section class="os-doc-service">
            <h2>{{ data_get($bloque, 'titulo') }}</h2>
            <table><thead><tr><th>Control</th><th>Registro</th></tr></thead><tbody>
                @foreach((array) data_get($bloque, 'items', []) as $respuesta)
                    <tr><td>{{ data_get($respuesta, 'etiqueta') }}</td><td>{{ \Illuminate\Support\Str::headline(data_get($respuesta, 'valor', '')) }}</td></tr>
                @endforeach
            </tbody></table>
        </section>
    @endforeach

    @if(data_get($documento, 'servicio.trabajos_correctivos'))
        <section class="os-doc-service">
            <h2>TRABAJOS CORRECTIVOS REGISTRADOS</h2>
            <table><thead><tr><th>N.º</th><th>Descripción</th></tr></thead><tbody>
                @foreach(data_get($documento, 'servicio.trabajos_correctivos', []) as $trabajo)
                    <tr><td>{{ data_get($trabajo, 'orden') }}</td><td>{{ data_get($trabajo, 'descripcion') }}</td></tr>
                @endforeach
            </tbody></table>
        </section>
    @endif

    @if(data_get($documento, 'servicio.servicios_recomendados'))
        <section class="os-doc-service">
            <h2>SERVICIOS RECOMENDADOS</h2>
            <table><thead><tr><th>Descripción</th><th>Kilometraje</th><th>Horas</th></tr></thead><tbody>
                @foreach(data_get($documento, 'servicio.servicios_recomendados', []) as $recomendado)
                    <tr><td>{{ data_get($recomendado, 'descripcion') }}</td><td>{{ data_get($recomendado, 'kilometraje') ?? '—' }}</td><td>{{ data_get($recomendado, 'horas') ?? '—' }}</td></tr>
                @endforeach
            </tbody></table>
        </section>
    @endif

    @if(data_get($documento, 'servicio.marcas_dano'))
        <section class="os-doc-service">
            <h2>ESTADO FÍSICO REGISTRADO</h2>
            <table><thead><tr><th>Vista</th><th>Tipo</th><th>Observación</th></tr></thead><tbody>
                @foreach(data_get($documento, 'servicio.marcas_dano', []) as $marca)
                    <tr><td>{{ data_get($marca, 'vista_etiqueta') }}</td><td>{{ data_get($marca, 'tipo_etiqueta') }}</td><td>{{ data_get($marca, 'observacion') ?: '—' }}</td></tr>
                @endforeach
            </tbody></table>
        </section>
    @endif

    @if(data_get($documento, 'servicio.evidencias'))
        <section class="os-doc-service">
            <h2>FOTOGRAFÍAS DEL ESTADO DEL VEHÍCULO</h2>
            <div style="display:flex;flex-wrap:wrap;gap:12px">
                @foreach(data_get($documento, 'servicio.evidencias', []) as $indiceFoto => $foto)
                    <figure style="margin:0;max-width:180px;break-inside:avoid">
                        <a href="{{ route('ordenes-servicio.documentos.foto', [$orden, $cierre, $indiceFoto]) }}" target="_blank" rel="noopener">
                            <img src="{{ route('ordenes-servicio.documentos.foto', [$orden, $cierre, $indiceFoto, 'miniatura' => 1]) }}" alt="{{ data_get($foto, 'descripcion') ?: 'Estado del vehículo' }}" style="max-width:180px;max-height:150px;object-fit:contain" loading="eager">
                        </a>
                        <figcaption>{{ data_get($foto, 'descripcion') ?: data_get($foto, 'nombre_original') }}</figcaption>
                    </figure>
                @endforeach
            </div>
        </section>
    @endif

    @if(data_get($documento, 'servicio.registros_ut_diarios'))
        <details class="os-doc-service no-print">
            <summary>Registro interno de UT de esta versión</summary>
            <table><thead><tr><th>Fecha</th><th>Técnico</th><th>UT realizadas</th><th>Observación</th></tr></thead><tbody>
                @foreach(data_get($documento, 'servicio.registros_ut_diarios', []) as $registroUt)
                    <tr><td>{{ $fecha(data_get($registroUt, 'fecha')) }}</td><td>{{ data_get($registroUt, 'tecnico_nombre') }}</td><td>{{ data_get($registroUt, 'ut') }}</td><td>{{ data_get($registroUt, 'observacion') }}</td></tr>
                @endforeach
            </tbody></table>
        </details>
    @endif

    @if($tieneEntrega)
        <section class="os-doc-grid cuatro os-doc-reception">
            <div><span>Entrega real</span><b>{{ $fecha(data_get($documento, 'entrega.fecha_real')) }} {{ $hora(data_get($documento, 'entrega.hora_real')) }}</b></div>
            <div><span>Km / horas de salida</span><b>{{ data_get($documento, 'entrega.kilometraje_salida') ?: '—' }} / {{ data_get($documento, 'entrega.horas_salida') ?: '—' }}</b></div>
            <div><span>Jefe de taller</span><b>{{ data_get($documento, 'entrega.jefe_taller') ?: '—' }}</b></div>
            <div><span>Técnico asignado</span><b>{{ data_get($documento, 'entrega.tecnico') ?: '—' }}</b></div>
            <div class="cuadruple">
                <span>Conformidad del cliente</span>
                <b>{{ data_get($documento, 'entrega.conformidad_cliente') ? 'Registrada' : 'Pendiente' }}
                    @if(data_get($documento, 'entrega.conformidad_cliente_at'))
                        · {{ $fecha(data_get($documento, 'entrega.conformidad_cliente_at')) }}
                    @endif
                </b>
            </div>
        </section>
    @endif

    <section class="os-doc-final">
        <div>
            <span>Proforma final</span>
            <b>{{ data_get($documento, 'proforma_final.numero') }}</b>
            <small>Aceptada {{ $fecha(data_get($documento, 'proforma_final.aceptada_at')) }}</small>
        </div>
        <div>
            <span>Forma de pago</span>
            <b>{{ data_get($documento, 'proforma_final.forma_pago') ?: '—' }}</b>
        </div>
        <div>
            <span>Responsable de cierre</span>
            <b>{{ data_get($documento, 'cierre.cerrada_por') }}</b>
        </div>
        <div class="os-doc-status">
            <span>Resultado</span>
            <b>LISTA PARA FACTURACIÓN</b>
        </div>
    </section>

    <footer class="os-doc-footer">
        <span>Versión {{ $cierre->version }}</span>
        <span>Integridad SHA-256: {{ $cierre->documento_hash }}</span>
        <span>Generado: {{ $cierre->cerrada_at->format('d/m/Y H:i') }}</span>
    </footer>
</article>
@endsection
