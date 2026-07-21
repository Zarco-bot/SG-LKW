@extends('layouts.app')
@section('titulo', 'Sucursales')

@section('content')
<div class="migas"><a href="{{ route('home') }}">Inicio</a> / Sucursales</div>
<div class="pg-header"><div><h1>Sucursales</h1><div class="sub">Una sucursal con usuarios activos no puede desactivarse.</div></div></div>

<div class="accesos" style="grid-template-columns:repeat(auto-fill,minmax(300px,1fr))">
    @foreach($sucursales as $s)
    <form method="POST" action="{{ route('admin.sucursales.update', $s) }}" class="panel">
        @csrf @method('PUT')
        <div class="panel-cab"><span>{{ $s->codigo }}</span>
            <span class="estado {{ $s->activo?'e-verde':'e-rojo' }}">{{ $s->activo?'Activa':'Inactiva' }}</span></div>
        <div class="panel-cuerpo">
            <div class="campo"><label>Nombre</label><input class="control" name="nombre" required value="{{ $s->nombre }}" @cannot('sucursales.editar') disabled @endcannot></div>
            <div class="campo"><label>Ciudad</label><input class="control" name="ciudad" required value="{{ $s->ciudad }}" @cannot('sucursales.editar') disabled @endcannot></div>
            <div class="campo"><label>Direccion</label><input class="control" name="direccion" value="{{ $s->direccion }}" @cannot('sucursales.editar') disabled @endcannot></div>
            <div class="campo"><label>Telefono</label><input class="control" name="telefono" value="{{ $s->telefono }}" @cannot('sucursales.editar') disabled @endcannot></div>
            @can('sucursales.editar')
            <label style="font-weight:400;font-size:13px"><input type="hidden" name="activo" value="0"><input type="checkbox" name="activo" value="1" @checked($s->activo)> Sucursal activa</label>
            @endcan
            <div class="txsuave mt8" style="font-size:12px">{{ $s->usuarios_count }} usuario(s) asignado(s)</div>
        </div>
        @can('sucursales.editar')
        <div class="panel-cab" style="border-top:1px solid var(--borde);border-bottom:0"><span></span>
            <button class="btn btn-primario btn-sm" type="submit">Guardar</button></div>
        @endcan
    </form>
    @endforeach
</div>
@endsection
