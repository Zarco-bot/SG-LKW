@extends('layouts.auth')
@section('titulo', 'Cambiar contrasena')

@section('content')
<div class="alerta alerta-aviso" style="margin-top:0">
    Por seguridad debes cambiar tu contrasena antes de continuar.
</div>
<form method="POST" action="{{ route('password.cambio.guardar') }}">
    @csrf @method('PUT')
    <div class="campo">
        <label for="current_password">Contrasena actual (o temporal)</label>
        <input id="current_password" class="control @error('current_password') error @enderror" type="password" name="current_password" required autofocus autocomplete="current-password">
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
    <button type="submit" class="btn btn-primario" style="width:100%;justify-content:center">Guardar y continuar</button>
</form>
@endsection
