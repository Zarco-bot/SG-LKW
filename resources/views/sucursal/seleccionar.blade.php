@extends('layouts.auth')
@section('titulo', 'Seleccionar sucursal')

@section('content')
<h2 style="font-size:16px;margin:0 0 4px">¿En que sucursal trabajaras?</h2>
<p class="txsuave" style="font-size:13px;margin:0 0 16px">
    Toda la informacion que veas y registres correspondera a la sucursal que elijas.
</p>

@if($sucursales->isEmpty())
    <div class="alerta alerta-aviso">Tu cuenta no tiene ninguna sucursal activa autorizada. Comunicate con el administrador.</div>
@else
    <div class="suc-lista">
        @foreach($sucursales as $s)
            <form method="POST" action="{{ route('sucursal.guardar') }}">
                @csrf
                <input type="hidden" name="sucursal_id" value="{{ $s->id }}">
                <div class="suc-op">
                    <div style="display:flex;align-items:center;gap:12px">
                        <span class="cod">{{ $s->codigo }}</span>
                        <div class="info">
                            <b>{{ $s->nombre }}</b>
                            <span>{{ $s->ciudad }}@if($s->direccion) · {{ $s->direccion }}@endif</span>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primario btn-sm">Ingresar a esta sucursal</button>
                </div>
            </form>
        @endforeach
    </div>
@endif

@if(auth()->user()->esNacional())
    <form method="POST" action="{{ route('sucursal.guardar') }}" style="margin-top:16px">
        @csrf
        <input type="hidden" name="contexto" value="nacional">
        <div class="suc-op">
            <div class="info"><b>Vista nacional — solo consulta</b><span>Consultar las sucursales autorizadas sin crear ni modificar datos.</span></div>
            <button type="submit" class="btn btn-sec btn-sm">Entrar a vista nacional</button>
        </div>
    </form>
@endif

<p style="text-align:center;margin:16px 0 0">
    <form method="POST" action="{{ route('logout') }}" style="display:inline">
        @csrf <button type="submit" class="btn btn-sec btn-sm">Cerrar sesion</button>
    </form>
</p>
@endsection
