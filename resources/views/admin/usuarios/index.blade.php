@extends('layouts.app')
@section('titulo', 'Usuarios')

@section('content')
<div class="migas"><a href="{{ route('home') }}">Inicio</a> / Usuarios</div>
<div class="pg-header">
    <div><h1>Usuarios</h1><div class="sub">Cuentas de {{ auth()->user()->enVistaNacional() ? 'las sucursales autorizadas' : ($sucursal?->nombre ?? 'la sucursal activa') }} · {{ $usuarios->total() }} en total</div></div>
    @can('usuarios.crear')<a class="btn btn-primario" href="{{ route('admin.usuarios.create') }}"><x-icon name="plus" style="width:15px;height:15px"/> Crear usuario</a>@endcan
</div>

@if(session('password_temporal'))
<div class="alerta alerta-aviso">
    <strong>Contrasena temporal:</strong> <code style="font-size:14px">{{ session('password_temporal') }}</code>
    — Entregala de forma segura. No volvera a mostrarse; el usuario debera cambiarla al entrar.
</div>
@endif

<form method="GET" class="panel mb12">
    <div class="panel-cuerpo">
        <div class="fila">
            <input class="control" style="max-width:260px" type="text" name="q" value="{{ request('q') }}" placeholder="Buscar por nombre o correo…">
            <select class="control" style="max-width:200px" name="rol_id">
                <option value="">Todos los roles</option>
                @foreach($roles as $r)<option value="{{ $r->id }}" @selected(request('rol_id')==$r->id)>{{ $r->nombre }}</option>@endforeach
            </select>
            <select class="control" style="max-width:170px" name="estado">
                <option value="">Activos e inactivos</option>
                <option value="activos" @selected(request('estado')==='activos')>Solo activos</option>
                <option value="inactivos" @selected(request('estado')==='inactivos')>Solo inactivos</option>
            </select>
            <button class="btn btn-primario btn-sm" type="submit">Filtrar</button>
            <a class="btn btn-sec btn-sm" href="{{ route('admin.usuarios.index') }}">Limpiar</a>
        </div>
    </div>
</form>

<div class="panel">
    @if($usuarios->isEmpty())
        <div class="vacio grande"><strong>No hay usuarios con ese filtro.</strong><div class="txsuave">Crea el primero o ajusta la busqueda.</div></div>
    @else
    <div style="overflow-x:auto">
    <table class="tabla">
        <thead><tr><th>Usuario</th><th>Rol</th><th>Alcance</th><th>Estado</th><th>Ultimo acceso</th><th class="num">Acciones</th></tr></thead>
        <tbody>
        @foreach($usuarios as $usr)
            <tr @if(!$usr->activo) style="opacity:.6" @endif>
                <td><strong>{{ $usr->name }}</strong><div class="txsuave" style="font-size:12px">{{ $usr->email }}</div></td>
                <td>{{ $usr->rol?->nombre ?? '—' }}</td>
                <td><span class="estado {{ $usr->alcanceEfectivo()==='nacional' ? 'e-azul':'e-gris' }}">{{ $usr->alcanceEfectivo()==='nacional' ? 'Nacional':'Sucursal' }}</span></td>
                <td><span class="estado {{ $usr->activo ? 'e-verde':'e-rojo' }}">{{ $usr->activo ? 'Activo':'Inactivo' }}</span></td>
                <td class="txsuave" style="font-size:12px">{{ $usr->last_login_at?->format('d/m/Y H:i') ?? 'Nunca' }}</td>
                <td class="num" style="white-space:nowrap">
                    @if(auth()->user()->puedeAdministrarUsuario($usr))
                    @can('usuarios.editar')<a class="btn btn-sec btn-sm" href="{{ route('admin.usuarios.edit', $usr) }}">Editar</a>@endcan
                    @can('usuarios.resetear_password')
                    <form method="POST" action="{{ route('admin.usuarios.reset', $usr) }}" style="display:inline" onsubmit="return confirm('¿Restablecer la contrasena de {{ $usr->name }}?')">
                        @csrf <button class="btn btn-sec btn-sm">Reset</button>
                    </form>@endcan
                    @can('usuarios.desactivar')
                    <form method="POST" action="{{ route('admin.usuarios.toggle', $usr) }}" style="display:inline" onsubmit="return confirm('¿{{ $usr->activo?'Desactivar':'Activar' }} la cuenta de {{ $usr->name }}?')">
                        @csrf <button class="btn {{ $usr->activo?'btn-peligro':'btn-sec' }} btn-sm">{{ $usr->activo?'Desactivar':'Activar' }}</button>
                    </form>@endcan
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
</div>
<div class="mt12">{{ $usuarios->links() }}</div>
@endsection
