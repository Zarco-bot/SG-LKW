@extends('layouts.app')
@section('titulo', 'Permisos del rol')

@section('content')
<div class="migas"><a href="{{ route('home') }}">Inicio</a> / <a href="{{ route('admin.roles.index') }}">Roles</a> / {{ $rol->nombre }}</div>
<div class="pg-header"><div><h1>Permisos: {{ $rol->nombre }}</h1><div class="sub">Los cambios rigen de inmediato para los usuarios con este rol y quedan en la auditoria.</div></div></div>

<form method="POST" action="{{ route('admin.roles.update', $rol) }}">
    @csrf @method('PUT')
    <div class="panel mb12"><div class="panel-cuerpo">
        <div class="fila">
            <div class="campo" style="flex:2;min-width:220px"><label for="nombre">Nombre</label><input id="nombre" class="control" name="nombre" required value="{{ old('nombre',$rol->nombre) }}"></div>
            <div class="campo" style="flex:1;min-width:180px"><label for="alcance">Alcance</label>
                <select id="alcance" class="control" name="alcance" required>
                    <option value="sucursal" @selected($rol->alcance==='sucursal')>Solo su sucursal</option>
                    <option value="nacional" @selected($rol->alcance==='nacional')>Nacional</option>
                </select>
            </div>
        </div>
        <div class="campo"><label for="descripcion">Descripcion</label><input id="descripcion" class="control" name="descripcion" value="{{ old('descripcion',$rol->descripcion) }}"></div>
        <label style="font-weight:400;font-size:13px"><input type="hidden" name="activo" value="0"><input type="checkbox" name="activo" value="1" @checked($rol->activo)> Rol activo</label>
    </div></div>

    @php $asignados = $rol->permisos->pluck('id')->all(); @endphp
    <div class="accesos">
        @foreach($permisos as $modulo => $lista)
        <div class="panel"><div class="panel-cab" style="text-transform:capitalize">{{ $modulo }}</div>
            <div class="panel-cuerpo">
                @foreach($lista as $p)
                    <label style="display:block;font-weight:400;font-size:13px;margin-bottom:5px">
                        <input type="checkbox" name="permisos[]" value="{{ $p->id }}" @checked(in_array($p->id, old('permisos',$asignados)))>
                        {{ \Database\Seeders\PermisoSeeder::ETIQUETAS_ACCION[$p->accion] ?? ucfirst($p->accion) }}
                    </label>
                @endforeach
            </div>
        </div>
        @endforeach
    </div>

    <div class="fila mt12" style="justify-content:space-between">
        <a class="btn btn-sec btn-sm" href="{{ route('admin.roles.index') }}">Cancelar</a>
        <button class="btn btn-primario btn-sm" type="submit">Guardar permisos</button>
    </div>
</form>
@endsection
