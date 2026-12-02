@extends('layouts.app')
@section('titulo', 'Roles y permisos')

@section('content')
<div class="migas"><a href="{{ route('home') }}">Inicio</a> / Roles y permisos</div>
<div class="pg-header"><div><h1>Roles y permisos</h1><div class="sub">La lista es ampliable: crea roles nuevos sin reprogramar.</div></div></div>

<div class="fila" style="align-items:flex-start">
    <div class="panel" style="flex:2;min-width:340px">
        <div class="panel-cab">Roles ({{ $roles->count() }})</div>
        <div style="overflow-x:auto">
        <table class="tabla">
            <thead><tr><th>Rol</th><th>Alcance</th><th class="num">Permisos</th><th class="num">Usuarios</th><th>Estado</th><th class="num">Accion</th></tr></thead>
            <tbody>
            @foreach($roles as $rol)
                <tr>
                    <td><strong>{{ $rol->nombre }}</strong><div class="txsuave" style="font-size:12px">{{ $rol->descripcion ?? $rol->slug }}@if($rol->es_sistema) · <span class="estado e-azul">Sistema</span>@endif</div></td>
                    <td><span class="estado {{ $rol->alcance==='nacional'?'e-azul':'e-gris' }}">{{ $rol->alcance==='nacional'?'Nacional':'Sucursal' }}</span></td>
                    <td class="num">{{ $rol->es_sistema ? 'Todos' : $rol->permisos_count }}</td>
                    <td class="num">{{ $rol->usuarios_count }}</td>
                    <td><span class="estado {{ $rol->activo?'e-verde':'e-rojo' }}">{{ $rol->activo?'Activo':'Inactivo' }}</span></td>
                    <td class="num">
                        @can('roles.editar')
                            @if(! $rol->es_sistema || auth()->user()->esSuperadmin())
                                <a class="btn btn-sec btn-sm" href="{{ route('admin.roles.edit', $rol) }}">Permisos</a>
                            @else
                                <span class="txsuave" style="font-size:12px">Solo superadmin</span>
                            @endif
                        @endcan
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    </div>

    @can('roles.crear')
    <form method="POST" action="{{ route('admin.roles.store') }}" class="panel" style="flex:1;min-width:260px">
        @csrf
        <div class="panel-cab">Crear rol nuevo</div>
        <div class="panel-cuerpo">
            <div class="campo"><label for="nombre">Nombre</label><input id="nombre" class="control" name="nombre" required maxlength="100" value="{{ old('nombre') }}" placeholder="Ej: Encargado de Garantias"></div>
            <div class="campo"><label for="descripcion">Descripcion</label><input id="descripcion" class="control" name="descripcion" maxlength="255" value="{{ old('descripcion') }}"></div>
            <div class="campo"><label for="alcance">Alcance por defecto</label>
                <select id="alcance" class="control" name="alcance" required>
                    <option value="sucursal">Solo su sucursal</option>
                    <option value="nacional">Nacional</option>
                </select>
            </div>
            <button class="btn btn-primario btn-sm" type="submit" style="width:100%;justify-content:center">Crear y asignar permisos</button>
        </div>
    </form>
    @endcan
</div>
@endsection
