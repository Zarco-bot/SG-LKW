<?php

namespace App\Http\Middleware;

use App\Models\Auditoria;
use App\Models\Sucursal;
use App\Services\RegistroAuditoria;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Flujo obligatorio de sucursal:
 *   Login -> seleccion de sucursal -> "Mi trabajo de hoy" -> datos filtrados.
 *
 * Si un usuario autenticado no tiene una sucursal activa valida en la sesion,
 * se le redirige al selector. Conserva la URL que intentaba abrir para volver
 * alli despues de elegir. Si la sucursal guardada quedo inactiva o dejo de
 * estar autorizada, se descarta y se vuelve a pedir.
 *
 * NO bloquea: login, logout, cambio obligatorio de contrasena, el propio
 * selector, /health ni las rutas de recuperacion (esas rutas no llevan este
 * middleware).
 */
class RequiereSucursalActiva
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (session('vista_nacional', false) === true) {
            if (! $user->esNacional()) {
                $request->session()->forget(['vista_nacional', 'sucursal_activa_id']);

                return redirect()->route('sucursal.seleccionar');
            }
            if (! $request->isMethodSafe()) {
                RegistroAuditoria::registrar(Auditoria::ACCESO_DENEGADO, [
                    'modulo' => 'sucursales', 'resultado' => 'denegado',
                    'descripcion' => 'Operacion de escritura bloqueada en vista nacional de solo consulta.',
                ]);
                abort(403, 'La vista nacional es de solo consulta. Elige una sucursal para realizar cambios.');
            }

            return $next($request);
        }
        $activa = (int) session('sucursal_activa_id', 0);

        $valida = $activa > 0
            && Sucursal::activas()->whereKey($activa)->exists()
            && $user->puedeUsarSucursal($activa);

        if (! $valida) {
            $request->session()->forget('sucursal_activa_id');
            // Conservar destino para volver tras elegir sucursal.
            if ($request->isMethod('get') && ! $request->expectsJson()) {
                $request->session()->put('url.intended', $request->fullUrl());
            }

            return redirect()->route('sucursal.seleccionar');
        }

        return $next($request);
    }
}
