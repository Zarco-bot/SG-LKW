@extends('layouts.auth')
@section('titulo', 'Recuperar contrasena')

@section('content')
<p class="txsuave" style="font-size:13px;margin-top:0">
    Ingresa tu correo y te enviaremos un enlace para restablecer tu contrasena.
    Si no lo recibes, pide al administrador que la restablezca.
</p>
<form method="POST" action="{{ route('password.email') }}">
    @csrf
    <div class="campo">
        <label for="email">Correo electronico</label>
        <input id="email" class="control @error('email') error @enderror" type="email" name="email"
               value="{{ old('email') }}" required autofocus placeholder="nombre@lkw.com.bo">
        @error('email')<div class="err">{{ $message }}</div>@enderror
    </div>
    <button type="submit" class="btn btn-primario" style="width:100%;justify-content:center">Enviar enlace</button>
    <p style="text-align:center;margin:12px 0 0"><a href="{{ route('login') }}" style="font-size:13px">Volver al inicio de sesion</a></p>
</form>
@endsection
