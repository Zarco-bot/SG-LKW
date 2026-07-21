@extends('layouts.app')
@section('titulo', $usuario->exists ? 'Editar usuario' : 'Crear usuario')

@section('content')
<div class="migas"><a href="{{ route('home') }}">Inicio</a> / <a href="{{ route('admin.usuarios.index') }}">Usuarios</a> / {{ $usuario->exists ? 'Editar' : 'Crear' }}</div>
<div class="pg-header"><div><h1>{{ $usuario->exists ? 'Editar usuario' : 'Crear usuario' }}</h1>
    <div class="sub">Sucursal: {{ $sucursal?->nombre ?? '—' }}</div></div></div>

<form method="POST" action="{{ $usuario->exists ? route('admin.usuarios.update', $usuario) : route('admin.usuarios.store') }}" class="panel" style="max-width:720px">
    @csrf @if($usuario->exists) @method('PUT') @endif
    <div class="panel-cuerpo">
        <div class="fila">
            <div class="campo" style="flex:1;min-width:240px">
                <label for="name">Nombre completo</label>
                <input id="name" class="control @error('name') error @enderror" name="name" required maxlength="150" value="{{ old('name', $usuario->name) }}">
                @error('name')<div class="err">{{ $message }}</div>@enderror
            </div>
            <div class="campo" style="flex:1;min-width:240px">
                <label for="email">Correo electronico</label>
                <input id="email" class="control @error('email') error @enderror" type="email" name="email" required value="{{ old('email', $usuario->email) }}">
                @error('email')<div class="err">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="fila">
            <div class="campo" style="flex:1;min-width:240px">
                <label for="rol_id">Rol</label>
                {{-- Solo se muestran los roles que el actor PUEDE asignar. Esto es
                     una mejora visual: la proteccion real esta en el servidor. --}}
                <select id="rol_id" class="control @error('rol_id') error @enderror" name="rol_id" required>
                    <option value="">— Selecciona —</option>
                    @foreach($roles as $r)
                        @if(auth()->user()->puedeAsignarRol($r))
                            <option value="{{ $r->id }}" @selected(old('rol_id',$usuario->rol_id)==$r->id)>{{ $r->nombre }}</option>
                        @endif
                    @endforeach
                </select>
                @error('rol_id')<div class="err">{{ $message }}</div>@enderror
            </div>
            <div class="campo" style="flex:1;min-width:240px">
                <label for="alcance">Alcance de consulta</label>
                <select id="alcance" class="control" name="alcance">
                    <option value="" @selected(old('alcance',$usuario->alcance)===null)>Segun el rol (recomendado)</option>
                    <option value="sucursal" @selected(old('alcance',$usuario->alcance)==='sucursal')>Solo su sucursal</option>
                    @if(auth()->user()->puedeOtorgarAlcanceNacional())
                        <option value="nacional" @selected(old('alcance',$usuario->alcance)==='nacional')>Nacional</option>
                    @endif
                </select>
                <div class="ayuda">La sucursal principal es la sucursal activa: {{ $sucursal?->nombre }}.
                    @unless(auth()->user()->puedeOtorgarAlcanceNacional()) El alcance nacional solo puede otorgarlo una autoridad autorizada. @endunless
                </div>
            </div>
        </div>
        @unless($usuario->exists)
        <div class="fila">
            <div class="campo" style="flex:1;min-width:240px">
                <label for="password">Contrasena inicial (opcional)</label>
                <input id="password" class="control @error('password') error @enderror" type="password" name="password" autocomplete="new-password" placeholder="Vacio = se genera automaticamente">
                @error('password')<div class="err">{{ $message }}</div>@enderror
            </div>
            <div class="campo" style="flex:1;min-width:240px">
                <label for="password_confirmation">Confirmar contrasena</label>
                <input id="password_confirmation" class="control" type="password" name="password_confirmation" autocomplete="new-password">
            </div>
        </div>
        <div class="ayuda">Si la dejas vacia, el sistema genera una contrasena temporal y la muestra una vez. En ambos casos el usuario debera cambiarla al entrar.</div>
        @endunless
    </div>
    <div class="panel-cab" style="border-top:1px solid var(--borde);border-bottom:0;justify-content:space-between">
        <a class="btn btn-sec btn-sm" href="{{ route('admin.usuarios.index') }}">Cancelar</a>
        <button class="btn btn-primario btn-sm" type="submit">{{ $usuario->exists ? 'Guardar cambios' : 'Crear usuario' }}</button>
    </div>
</form>
@endsection
