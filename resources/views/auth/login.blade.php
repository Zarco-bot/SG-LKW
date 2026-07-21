@extends('layouts.auth')
@section('titulo', 'Iniciar sesion')

@section('content')
<form method="POST" action="{{ route('login') }}">
    @csrf
    <div class="campo">
        <label for="email">Correo electronico</label>
        <input id="email" class="control @error('email') error @enderror" type="email" name="email"
               value="{{ old('email') }}" required autofocus autocomplete="email" placeholder="nombre@lkw.com.bo">
        @error('email')<div class="err">{{ $message }}</div>@enderror
    </div>
    <div class="campo">
        <label for="password">Contrasena</label>
        <input id="password" class="control" type="password" name="password" required autocomplete="current-password" placeholder="••••••••">
    </div>
    <div class="campo" style="display:flex;align-items:center;justify-content:space-between">
        <label style="font-weight:400;font-size:13px;margin:0"><input type="checkbox" name="remember"> Recordarme</label>
        <a href="{{ route('password.request') }}" style="font-size:13px">Olvide mi contrasena</a>
    </div>
    <button type="submit" class="btn btn-primario" style="width:100%;justify-content:center">Ingresar</button>
</form>
@endsection
