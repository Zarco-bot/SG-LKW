@extends('layouts.app')
@section('titulo', 'Editar '.$orden->numero)
@section('contenido-class', 'contenido-os')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/ordenes-servicio.css') }}?v={{ @filemtime(public_path('css/ordenes-servicio.css')) ?: '1' }}">
@endpush

@php
    $valor = fn (string $campo, mixed $predeterminado = '') => old($campo, data_get($orden, $campo, $predeterminado));
    $inventario = collect(old('inventario_recepcion', $orden->inventario_recepcion ?? []));
    $hora = fn (mixed $valor) => $valor ? substr((string) $valor, 0, 5) : '';
@endphp

@section('content')
<div class="os-migas">
    <a href="{{ route('home') }}">Inicio</a> /
    <a href="{{ route('ordenes-servicio.index') }}">Órdenes de servicio</a> /
    <a href="{{ route('ordenes-servicio.show', $orden) }}">{{ $orden->numero }}</a> /
    Editar
</div>

<div class="os-cabecera">
    <div>
        <span class="os-eyebrow">PARTE 2 · REGISTRO OPERATIVO</span>
        <h1>Editar Orden de Servicio</h1>
        <p>{{ $orden->numero }} · Los datos financieros marcados como internos no salen en el documento del cliente.</p>
    </div>
    <div class="os-cabecera-acciones">
        <a class="btn btn-sec" href="{{ route('ordenes-servicio.show', $orden) }}">Cancelar</a>
        <button class="btn btn-primario" form="ordenForm" type="submit">Guardar cambios</button>
    </div>
</div>

@if($errors->any())
    <div class="alerta alerta-error">
        <b>No se pudo guardar la OS.</b>
        <ul class="os-error-list">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
@endif

<form id="ordenForm" method="POST" action="{{ route('ordenes-servicio.update', $orden) }}">
    @csrf
    @method('PUT')
    <input type="hidden" name="lock_version" value="{{ $orden->lock_version }}">

    <section class="os-panel os-form-card">
        <header>
            <div><h2>Ingreso y referencias</h2><p>Fechas y referencias propias de la OS.</p></div>
        </header>
        <div class="os-form-grid cuatro">
            <label class="campo ancho-doble"><span>Nombre o referencia interna</span><input class="control" name="nombre" value="{{ $valor('nombre') }}" maxlength="180"></label>
            <label class="campo"><span>Forma de contacto</span>
                <select class="control" name="forma_contacto_cliente">
                    <option value="">Por definir</option>
                    @foreach($formasContacto as $clave => $etiqueta)
                        <option value="{{ $clave }}" @selected($valor('forma_contacto_cliente') === $clave)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </label>
            <label class="campo"><span>N.º pedido / orden cliente</span><input class="control" name="numero_orden_cliente" value="{{ $valor('numero_orden_cliente') }}"></label>
            <label class="campo"><span>Ingreso coordinado</span><input class="control" type="date" name="fecha_ingreso_coordinada" value="{{ old('fecha_ingreso_coordinada', $orden->fecha_ingreso_coordinada?->format('Y-m-d')) }}"></label>
            <label class="campo"><span>Hora coordinada</span><input class="control" type="time" name="hora_ingreso_coordinada" value="{{ old('hora_ingreso_coordinada', $hora($orden->hora_ingreso_coordinada)) }}"></label>
            <label class="campo"><span>Recepción real *</span><input class="control" required type="date" name="fecha_recepcion" value="{{ old('fecha_recepcion', $orden->fecha_recepcion?->format('Y-m-d')) }}"></label>
            <label class="campo"><span>Hora de recepción</span><input class="control" type="time" name="hora_recepcion" value="{{ old('hora_recepcion', $hora($orden->hora_recepcion)) }}"></label>
            <label class="campo"><span>Entrega estimada</span><input class="control" type="date" name="fecha_estimada_entrega" value="{{ old('fecha_estimada_entrega', $orden->fecha_estimada_entrega?->format('Y-m-d')) }}"></label>
            <label class="campo"><span>Hora estimada</span><input class="control" type="time" name="hora_estimada_entrega" value="{{ old('hora_estimada_entrega', $hora($orden->hora_estimada_entrega)) }}"></label>
            <label class="campo"><span>Código cliente</span><input class="control" name="codigo_cliente" value="{{ $valor('codigo_cliente') }}"></label>
        </div>
    </section>

    <section class="os-panel os-form-card">
        <header><div><h2>Cliente</h2><p>La identidad firmada en la Parte 1 queda bloqueada; los datos de contacto sí pueden actualizarse.</p></div></header>
        <div class="os-form-grid cuatro">
            <label class="campo"><span>Nombre *</span><input class="control" readonly name="cliente_nombre" value="{{ $valor('cliente_nombre') }}"></label>
            <label class="campo"><span>Persona de contacto</span><input class="control" name="cliente_contacto" value="{{ $valor('cliente_contacto') }}"></label>
            <label class="campo"><span>Empresa</span><input class="control" readonly name="cliente_empresa" value="{{ $valor('cliente_empresa') }}"></label>
            <label class="campo"><span>NIT</span><input class="control" readonly name="cliente_nit" value="{{ $valor('cliente_nit') }}"></label>
            <label class="campo"><span>Celular</span><input class="control" name="cliente_celular" value="{{ $valor('cliente_celular') }}"></label>
            <label class="campo"><span>Teléfono</span><input class="control" name="cliente_telefono" value="{{ $valor('cliente_telefono') }}"></label>
            <label class="campo ancho-doble"><span>Dirección</span><input class="control" name="cliente_direccion" value="{{ $valor('cliente_direccion') }}"></label>
            <label class="campo ancho-doble"><span>Correo</span><input class="control" type="email" name="cliente_email" value="{{ $valor('cliente_email') }}"></label>
        </div>
    </section>

    <div class="os-dos-columnas">
        <section class="os-panel os-form-card">
            <header><div><h2>Camión</h2><p>Los datos firmados en la proforma están bloqueados; se completan solo los datos propios de recepción.</p></div></header>
            <div class="os-form-grid dos">
                <label class="campo"><span>Marca / serie</span><input class="control" readonly name="vehiculo_marca_serie" value="{{ $valor('vehiculo_marca_serie') }}"></label>
                <label class="campo"><span>Modelo</span><input class="control" readonly name="vehiculo_modelo" value="{{ $valor('vehiculo_modelo') }}"></label>
                <label class="campo"><span>Año</span><input class="control" readonly type="number" name="vehiculo_anio" value="{{ $valor('vehiculo_anio') }}"></label>
                <label class="campo"><span>Color</span><input class="control" readonly name="vehiculo_color" value="{{ $valor('vehiculo_color') }}"></label>
                <label class="campo"><span>Motor</span><input class="control" readonly name="vehiculo_motor" value="{{ $valor('vehiculo_motor') }}"></label>
                <label class="campo"><span>Cilindrada (cc) · por confirmar</span><input class="control" type="number" min="0" name="vehiculo_cilindrada_cc" value="{{ $valor('vehiculo_cilindrada_cc') }}"></label>
                <label class="campo"><span>Placa</span><input class="control" readonly name="vehiculo_placa" value="{{ $valor('vehiculo_placa') }}"></label>
                <label class="campo"><span>Chasis / VIN</span><input class="control" readonly name="vehiculo_chasis" value="{{ $valor('vehiculo_chasis') }}"></label>
                <label class="campo"><span>Kilometraje</span><input class="control" type="number" min="0" name="vehiculo_kilometraje" value="{{ $valor('vehiculo_kilometraje') }}"></label>
                <label class="campo"><span>Horas</span><input class="control" type="number" min="0" step="0.01" name="vehiculo_horas" value="{{ $valor('vehiculo_horas') }}"></label>
                <label class="campo"><span>N.º interno empresa · por confirmar</span><input class="control" name="vehiculo_numero_empresa" value="{{ $valor('vehiculo_numero_empresa') }}"></label>
                <label class="campo"><span>Procedencia · por confirmar</span><input class="control" name="vehiculo_procedencia" value="{{ $valor('vehiculo_procedencia') }}"></label>
            </div>
        </section>

        <section class="os-panel os-form-card">
            <header><div><h2>Implemento</h2><p>Completar solamente cuando corresponda.</p></div></header>
            <div class="os-form-grid dos">
                <label class="campo ancho-doble"><span>Descripción</span><input class="control" readonly name="implemento_descripcion" value="{{ $valor('implemento_descripcion') }}"></label>
                <label class="campo"><span>Marca</span><input class="control" readonly name="implemento_marca" value="{{ $valor('implemento_marca') }}"></label>
                <label class="campo"><span>Modelo</span><input class="control" readonly name="implemento_modelo" value="{{ $valor('implemento_modelo') }}"></label>
                <label class="campo"><span>Año</span><input class="control" readonly type="number" name="implemento_anio" value="{{ $valor('implemento_anio') }}"></label>
                <label class="campo"><span>Color · por confirmar</span><input class="control" name="implemento_color" value="{{ $valor('implemento_color') }}"></label>
                <label class="campo"><span>Chasis / VIN · por confirmar</span><input class="control" name="implemento_chasis" value="{{ $valor('implemento_chasis') }}"></label>
                <label class="campo"><span>N.º interno empresa · por confirmar</span><input class="control" name="implemento_numero_empresa" value="{{ $valor('implemento_numero_empresa') }}"></label>
                <label class="campo"><span>Procedencia · por confirmar</span><input class="control" name="implemento_procedencia" value="{{ $valor('implemento_procedencia') }}"></label>
            </div>
        </section>
    </div>

    <section class="os-panel os-form-card">
        <header><div><h2>Recepción e inventario</h2><p>Constancia del estado en que ingresa la unidad.</p></div></header>
        <div class="os-form-grid cuatro">
            <label class="campo"><span>Cantidad de llaves *</span><input class="control" required type="number" min="0" max="20" name="cantidad_llaves" value="{{ $valor('cantidad_llaves', 1) }}"></label>
            <label class="campo"><span>Nivel de combustible (%)</span><input class="control" type="number" min="0" max="100" step="1" name="nivel_combustible" value="{{ $valor('nivel_combustible') }}"></label>
            <label class="campo ancho-completo"><span>Observaciones de recepción</span><textarea class="control" rows="3" name="observaciones_recepcion">{{ $valor('observaciones_recepcion') }}</textarea></label>
        </div>
        <div class="os-check-grid">
            @foreach($inventarioDefinido as $clave => $etiqueta)
                <label>
                    <input type="checkbox" name="inventario_recepcion[{{ $clave }}]" value="1" @checked((bool) $inventario->get($clave))>
                    <span>{{ $etiqueta }}</span>
                </label>
            @endforeach
        </div>
    </section>

    <section class="os-panel os-form-card">
        <header><div><h2>Trabajo realizado y cierre</h2><p>El detalle económico del cliente proviene de la última proforma aceptada.</p></div></header>
        <div class="os-form-grid dos">
            <label class="campo"><span>Diagnóstico / resumen final *</span><textarea class="control" rows="6" name="diagnostico_actual">{{ $valor('diagnostico_actual') }}</textarea></label>
            <label class="campo"><span>Recomendaciones</span><textarea class="control" rows="6" name="recomendaciones">{{ $valor('recomendaciones') }}</textarea></label>
            <div class="os-internal-box">
                <span>DATO INTERNO · NO SALE EN EL DOCUMENTO CLIENTE</span>
                <label class="campo"><span>Costo total interno (Bs.)</span><input class="control" type="number" min="0.01" step="0.01" name="costo_total_interno" value="{{ $valor('costo_total_interno') }}"></label>
                <p>Total aprobado: <b>Bs. {{ number_format((float) $resumenCierre['total'], 2, ',', '.') }}</b></p>
                <p>Indicador: <b>{{ $resumenCierre['indicador'] !== null ? number_format($resumenCierre['indicador'], 2, ',', '.') : 'Pendiente de costo' }}</b></p>
                <small>Cálculo provisional: total cobrado ÷ costo total interno. LKW debe confirmar la fórmula definitiva y si 2,00 exacto es aceptable.</small>
            </div>
        </div>
    </section>

    <details class="os-panel os-optional-block">
        <summary>Datos de entrega física y conformidad · pendientes de confirmación con LKW</summary>
        <div class="os-form-grid cuatro">
            <label class="campo"><span>Fecha de entrega real</span><input class="control" type="date" name="fecha_entrega_real" value="{{ old('fecha_entrega_real', $orden->fecha_entrega_real?->format('Y-m-d')) }}"></label>
            <label class="campo"><span>Hora de entrega real</span><input class="control" type="time" name="hora_entrega_real" value="{{ old('hora_entrega_real', $hora($orden->hora_entrega_real)) }}"></label>
            <label class="campo"><span>Kilometraje de salida</span><input class="control" type="number" min="0" name="vehiculo_kilometraje_salida" value="{{ $valor('vehiculo_kilometraje_salida') }}"></label>
            <label class="campo"><span>Horas de salida</span><input class="control" type="number" min="0" step="0.01" name="vehiculo_horas_salida" value="{{ $valor('vehiculo_horas_salida') }}"></label>
            <label class="campo"><span>Jefe de taller</span><input class="control" name="jefe_taller_responsable" value="{{ $valor('jefe_taller_responsable') }}"></label>
            <label class="campo"><span>Técnico asignado</span><input class="control" name="tecnico_asignado" value="{{ $valor('tecnico_asignado') }}"></label>
            <label class="os-check-confirm ancho-doble"><input type="checkbox" name="conformidad_cliente" value="1" @checked((bool) $valor('conformidad_cliente', false))><span>Registrar conformidad simple del cliente</span></label>
        </div>
    </details>

    <div class="os-form-actions">
        <a class="btn btn-sec" href="{{ route('ordenes-servicio.show', $orden) }}">Cancelar</a>
        <button class="btn btn-primario" type="submit">Guardar Orden de Servicio</button>
    </div>
</form>
@endsection
