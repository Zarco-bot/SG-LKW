@extends('layouts.app')
@section('titulo', 'Auditoria')

@section('content')
<div class="migas"><a href="{{ route('home') }}">Inicio</a> / Auditoria</div>
<div class="pg-header"><div><h1>Bitacora de auditoria</h1>
    <div class="sub">Accesos, intentos, bloqueos y cambios sensibles. Solo lectura.</div></div></div>

<form method="GET" class="panel mb12"><div class="panel-cuerpo">
    <div class="fila">
        <input class="control" style="max-width:230px" name="q" value="{{ request('q') }}" placeholder="Correo o descripcion…">
        <select class="control" style="max-width:190px" name="accion">
            <option value="">Todas las acciones</option>
            @foreach($acciones as $a)<option value="{{ $a }}" @selected(request('accion')===$a)>{{ str_replace('_',' ',$a) }}</option>@endforeach
        </select>
        <select class="control" style="max-width:170px" name="resultado">
            <option value="">Todos los resultados</option>
            @foreach(['ok'=>'Correcto','fallo'=>'Fallo','denegado'=>'Denegado','bloqueado'=>'Bloqueado'] as $v=>$l)
                <option value="{{ $v }}" @selected(request('resultado')===$v)>{{ $l }}</option>@endforeach
        </select>
        <input class="control" style="max-width:150px" type="date" name="desde" value="{{ request('desde') }}">
        <input class="control" style="max-width:150px" type="date" name="hasta" value="{{ request('hasta') }}">
        <button class="btn btn-primario btn-sm" type="submit">Filtrar</button>
        <a class="btn btn-sec btn-sm" href="{{ route('admin.auditoria.index') }}">Limpiar</a>
    </div>
</div></form>

<div class="panel">
    @if($registros->isEmpty())
        <div class="vacio grande"><strong>Sin registros para el filtro.</strong></div>
    @else
    <div style="overflow-x:auto">
    <table class="tabla">
        <thead><tr><th>Fecha y hora</th><th>Usuario / correo</th><th>Accion</th><th>Descripcion</th><th>Resultado</th><th>IP</th></tr></thead>
        <tbody>
        @foreach($registros as $r)
            @php $color = ['ok'=>'e-verde','fallo'=>'e-amar','denegado'=>'e-rojo','bloqueado'=>'e-rojo'][$r->resultado] ?? 'e-gris'; @endphp
            <tr>
                <td style="white-space:nowrap">{{ $r->created_at?->format('d/m/Y H:i:s') }}</td>
                <td>{{ $r->usuario?->name ?? '—' }}<div class="txsuave" style="font-size:12px">{{ $r->email }}</div></td>
                <td><code style="font-size:12px">{{ $r->accion }}</code></td>
                <td style="max-width:320px">{{ $r->descripcion }}
                    @if($r->datos_antes || $r->datos_despues)<div class="txsuave" style="font-size:11.5px;margin-top:2px">antes: {{ \Illuminate\Support\Str::limit(json_encode($r->datos_antes, JSON_UNESCAPED_UNICODE),60) }} → despues: {{ \Illuminate\Support\Str::limit(json_encode($r->datos_despues, JSON_UNESCAPED_UNICODE),60) }}</div>@endif
                </td>
                <td><span class="estado {{ $color }}">{{ $r->resultado }}</span></td>
                <td class="txsuave" style="font-size:12px">{{ $r->ip }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
</div>
<div class="mt12">{{ $registros->links() }}</div>
@endsection
