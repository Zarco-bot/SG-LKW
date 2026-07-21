@extends('layouts.app')
@section('titulo', 'Mi perfil')

@section('content')
<div class="pg-header"><div><h1>Mi perfil</h1><div class="sub">Datos de tu cuenta y contrasena</div></div></div>

<div class="panel" style="max-width:640px">
    <div class="panel-cab">Datos de la cuenta</div>
    <div class="panel-cuerpo">
        <table class="tabla">
            <tbody>
                <tr><td class="txsuave">Nombre</td><td><strong>{{ $user->name }}</strong></td></tr>
                <tr><td class="txsuave">Correo</td><td>{{ $user->email }}</td></tr>
                <tr><td class="txsuave">Rol</td><td>{{ $user->rol_label }}</td></tr>
                <tr><td class="txsuave">Sucursal principal</td><td>{{ $user->sucursal?->nombre ?? '—' }}</td></tr>
                <tr><td class="txsuave">Alcance</td><td>{{ $user->alcanceEfectivo() === 'nacional' ? 'Nacional' : 'Por sucursal' }}</td></tr>
                <tr><td class="txsuave">Ultimo acceso</td><td>{{ $user->last_login_at?->format('d/m/Y H:i') ?? 'Ahora' }}</td></tr>
            </tbody>
        </table>
    </div>
</div>

<div class="panel" style="max-width:640px">
    <div class="panel-cab">Cambiar mi contrasena</div>
    <div class="panel-cuerpo">
        <form method="POST" action="{{ route('perfil.password') }}">
            @csrf @method('PUT')
            <div class="campo">
                <label for="current_password">Contrasena actual</label>
                <input id="current_password" class="control @error('current_password') error @enderror" type="password" name="current_password" required autocomplete="current-password">
                @error('current_password')<div class="err">{{ $message }}</div>@enderror
            </div>
            <div class="campo">
                <label for="password">Nueva contrasena</label>
                <input id="password" class="control @error('password') error @enderror" type="password" name="password" required autocomplete="new-password">
                <div class="ayuda">Minimo {{ config('lkw.password.min') }} caracteres, con mayusculas, minusculas y numeros.</div>
                @error('password')<div class="err">{{ $message }}</div>@enderror
            </div>
            <div class="campo">
                <label for="password_confirmation">Confirmar nueva contrasena</label>
                <input id="password_confirmation" class="control" type="password" name="password_confirmation" required autocomplete="new-password">
            </div>
            <button type="submit" class="btn btn-primario">Actualizar contrasena</button>
        </form>
    </div>
</div>
@endsection
