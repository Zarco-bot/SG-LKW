@extends('layouts.auth')
@section('titulo', 'Restablecer contrasena')

@section('content')
<form method="POST" action="{{ route('password.store') }}">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <div class="campo">
        <label for="email">Correo electronico</label>
        <input id="email" class="control" type="email" name="email" value="{{ $email ?? old('email') }}" required autofocus>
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
    <button type="submit" class="btn btn-primario" style="width:100%;justify-content:center">Restablecer contrasena</button>
</form>
@endsection
