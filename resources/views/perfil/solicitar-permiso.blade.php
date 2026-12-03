@extends('layouts.app')
@section('titulo', 'Solicitar permisos')
@section('content')
<div class="pg-header"><div><h1>Solicitar autorización</h1><div class="sub">La cuenta administradora revisará tu solicitud antes de activar el acceso.</div></div></div>
<div class="grid-2">
    <div class="card"><h2>Enviar una solicitud</h2><p class="sub">Solicita únicamente la operación que necesitas. Si vienes de una proforma, quedará vinculada a ese documento.</p>
        <form method="POST" action="{{ route('permisos.solicitudes.store') }}">@csrf
            @if($proforma)<input type="hidden" name="proforma_id" value="{{ $proforma->id }}"><p><b>Proforma:</b> {{ $proforma->numero }}</p>@endif
            <label class="campo"><span>Operación solicitada</span><select class="control" name="permiso_id" required><option value="">Selecciona una opción</option>@foreach($permisos as $permiso)<option value="{{ $permiso->id }}">{{ \Database\Seeders\PermisoSeeder::ETIQUETAS_ACCION[$permiso->accion] ?? $permiso->nombre }}</option>@endforeach</select></label>
            <label class="campo"><span>Motivo</span><textarea name="motivo" rows="4" maxlength="2000" placeholder="Explica para qué necesitas el permiso"></textarea></label>
            <button class="btn btn-primario" type="submit">Enviar solicitud</button>
        </form>
    </div>
    <div class="card tabla-wrap"><h2 style="padding:16px 16px 8px">Mis solicitudes</h2><table class="tabla"><thead><tr><th>Operación</th><th>Documento</th><th>Estado</th><th>Fecha</th></tr></thead><tbody>
        @forelse($propias as $solicitud)<tr><td>{{ \Database\Seeders\PermisoSeeder::ETIQUETAS_ACCION[$solicitud->permiso->accion] ?? $solicitud->permiso->nombre }}</td><td>{{ $solicitud->proforma?->numero ?? 'Permiso general' }}</td><td><span class="estado {{ $solicitud->estado==='aprobada'?'e-verde':($solicitud->estado==='rechazada'?'e-rojo':'e-azul') }}">{{ ucfirst($solicitud->estado) }}@if($solicitud->consumido_en) · utilizada @endif</span></td><td>{{ $solicitud->created_at->format('d/m/Y H:i') }}</td></tr>@empty<tr><td colspan="4" class="txsuave">Todavía no has enviado solicitudes.</td></tr>@endforelse
    </tbody></table></div>
</div>
@endsection
