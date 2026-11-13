@extends('layouts.app')
@section('titulo', 'Editar '.$orden->numero)
@section('contenido-class', 'contenido-os')
@section('body-class', 'doc-modo')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/documento.css') }}?v={{ @filemtime(public_path('css/documento.css')) ?: '1' }}">
<link rel="stylesheet" href="{{ asset('css/ordenes-servicio.css') }}?v={{ @filemtime(public_path('css/ordenes-servicio.css')) ?: '1' }}">
@endpush

@section('content')
<div class="doc-cabecera no-print">
    <div>
        <div class="doc-ruta">
            <a href="{{ route('ordenes-servicio.show', $orden) }}">{{ $orden->numero }}</a> / Rellenar
        </div>
        <div class="doc-ref">Orden de Servicio</div>
    </div>
    <div class="doc-derecha">
        <a class="btn btn-sec" href="{{ route('ordenes-servicio.show', $orden) }}">Cancelar</a>
    </div>
</div>

@if($errors->any())
    <div class="alerta alerta-error" role="alert">
        <b>No se pudo guardar la OS.</b>
        <ul class="os-error-list">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
@endif

{{-- enctype: sin esto las fotografías del estado físico no llegan al servidor. --}}
<form id="ordenForm" method="POST" enctype="multipart/form-data"
      action="{{ route('ordenes-servicio.update', $orden) }}">
    @csrf
    @method('PUT')
    <input type="hidden" name="lock_version" value="{{ $orden->lock_version }}">

    {{-- La misma hoja que se ve en la OS, con los campos abiertos. --}}
    @include('ordenes-servicio._hoja', [
        'orden' => $orden,
        'inventarioDefinido' => $inventarioDefinido,
        'formasContacto' => $formasContacto,
        'ultimaAceptada' => null,
        'editable' => true,
    ])
</form>

<div class="doc-barra no-print">
    <span class="doc-total">
        Total aprobado
        <b>Bs. {{ number_format((float) $resumenCierre['total'], 2, ',', '.') }}</b>
    </span>
    <span class="doc-sep"></span>
    <span class="doc-dato">
        Ratio interno
        <b>{{ $resumenCierre['indicador'] !== null ? number_format($resumenCierre['indicador'], 2, ',', '.') : 'sin costo' }}</b>
    </span>
    <span class="doc-acciones">
        <a class="btn btn-sec" href="{{ route('ordenes-servicio.show', $orden) }}">Cancelar</a>
        <button class="btn btn-primario" form="ordenForm" type="submit">Guardar Orden de Servicio</button>
    </span>
</div>
@endsection
