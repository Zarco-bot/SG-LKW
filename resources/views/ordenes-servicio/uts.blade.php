@extends('layouts.app')
@section('titulo', 'UT diarias · '.$orden->numero)

@section('content')
@php($puedeEditar = ! auth()->user()->enVistaNacional() && $orden->admiteEdicion() && auth()->user()->can('ordenes_servicio.registrar_ut'))
<div class="pg-header">
    <div><h1>UT diarias</h1><div class="sub">{{ $orden->numero }} · {{ $orden->cliente_nombre }} · {{ $orden->vehiculo_placa }}</div></div>
    <a class="btn btn-sec" href="{{ route('ordenes-servicio.show', $orden) }}">Volver a la Orden de Servicio</a>
</div>
<p class="sub">Registra las UT realizadas por cada técnico y fecha. Total registrado en esta OS: <strong>{{ number_format((float) $totalUt, 2, ',', '.') }} UT</strong>.</p>

@if($errors->any())
    <div class="alert alert-error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

@if($puedeEditar)
<section class="card" style="padding:20px;margin:18px 0">
    <h2>Agregar registro</h2>
    <form method="POST" action="{{ route('ordenes-servicio.uts.store', $orden) }}">
        @csrf
        <div class="grid-2">
            <label class="campo"><span>Fecha</span><input name="fecha" type="date" max="{{ today()->format('Y-m-d') }}" value="{{ old('fecha', today()->format('Y-m-d')) }}" required></label>
            <label class="campo"><span>Técnico</span><input name="tecnico_nombre" maxlength="180" value="{{ old('tecnico_nombre') }}" required></label>
            <label class="campo"><span>UT realizadas</span><input name="ut" type="number" min="0.01" step="0.01" value="{{ old('ut') }}" required></label>
            <label class="campo"><span>Observación</span><input name="observacion" maxlength="1000" value="{{ old('observacion') }}"></label>
        </div>
        <button class="btn btn-primario" type="submit">Agregar UT</button>
    </form>
</section>
@else
    <p class="sub">{{ $orden->admiteEdicion() ? 'Puedes consultar los registros.' : 'Los registros están protegidos por el estado de la OS.' }}</p>
@endif

<section class="card tabla-wrap" style="margin-top:18px">
<table class="tabla">
    <thead><tr><th>Fecha</th><th>Técnico</th><th>UT</th><th>Observación</th>@if($puedeEditar)<th>Acciones</th>@endif</tr></thead>
    <tbody>
    @forelse($registros as $registro)
        <tr>
        @if($puedeEditar)
            @php($formId = 'ut-'.$registro->id)
            <td><input aria-label="Fecha del registro {{ $registro->id }}" form="{{ $formId }}" name="fecha" type="date" max="{{ today()->format('Y-m-d') }}" value="{{ $registro->fecha->format('Y-m-d') }}" required></td>
            <td><input aria-label="Técnico del registro {{ $registro->id }}" form="{{ $formId }}" name="tecnico_nombre" maxlength="180" value="{{ $registro->tecnico_nombre }}" required></td>
            <td><input aria-label="UT del registro {{ $registro->id }}" form="{{ $formId }}" name="ut" type="number" min="0.01" step="0.01" value="{{ $registro->ut }}" required style="width:100px"></td>
            <td><input aria-label="Observación del registro {{ $registro->id }}" form="{{ $formId }}" name="observacion" maxlength="1000" value="{{ $registro->observacion }}"></td>
            <td>
                <form id="{{ $formId }}" method="POST" action="{{ route('ordenes-servicio.uts.update', [$orden, $registro]) }}">@csrf @method('PUT')<button class="btn btn-sec" type="submit">Guardar</button></form>
                <form method="POST" action="{{ route('ordenes-servicio.uts.destroy', [$orden, $registro]) }}" onsubmit="return confirm('¿Eliminar este registro de UT?')">@csrf @method('DELETE')<button class="btn btn-sec" type="submit">Eliminar</button></form>
            </td>
        @else
            <td>{{ $registro->fecha->format('d/m/Y') }}</td><td>{{ $registro->tecnico_nombre }}</td><td>{{ number_format((float) $registro->ut, 2, ',', '.') }}</td><td>{{ $registro->observacion ?: '—' }}</td>
        @endif
        </tr>
    @empty
        <tr><td colspan="{{ $puedeEditar ? 5 : 4 }}">Todavía no hay UT registradas para esta OS.</td></tr>
    @endforelse
    </tbody>
</table>
</section>
{{ $registros->links() }}
@endsection
