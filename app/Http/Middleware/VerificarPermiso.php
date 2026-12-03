<?php

namespace App\Http\Middleware;

use App\Models\Auditoria;
use App\Models\Proforma;
use App\Models\SolicitudPermiso;
use App\Services\RegistroAuditoria;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Validacion de permisos EN EL SERVIDOR.
 *
 *   ->middleware('permiso:usuarios.ver')
 *   ->middleware('permiso:usuarios.ver|usuarios.crear')  (basta uno)
 *
 * Un intento sin permiso (por ejemplo escribiendo la URL a mano) devuelve 403
 * y queda registrado en la bitacora de auditoria. El menu solo oculta; esto
 * protege.
 */
class VerificarPermiso
{
    public function handle(Request $request, Closure $next, string $permisos): Response
    {
        if (! auth()->check()) {
            return redirect()->guest(route('login'));
        }

        $user = auth()->user();
        $lista = explode('|', $permisos);

        foreach ($lista as $permiso) {
            if ($user->tienePermiso(trim($permiso))) {
                return $next($request);
            }

            // Una autorización aprobada desde el panel administrador puede
            // habilitar una sola operación sobre una proforma concreta.
            $proforma = $request->route('proforma');
            if ($proforma instanceof Proforma
                && SolicitudPermiso::query()
                    ->where('user_id', $user->id)
                    ->where('proforma_id', $proforma->id)
                    ->whereHas('permiso', fn ($q) => $q->where('slug', trim($permiso)))
                    ->where('estado', 'aprobada')
                    ->whereNull('consumido_en')
                    ->exists()) {
                return $next($request);
            }
        }

        RegistroAuditoria::registrar(Auditoria::ACCESO_DENEGADO, [
            'user' => $user,
            'modulo' => explode('.', $lista[0])[0] ?? null,
            'descripcion' => 'Intento de acceso a '.$request->method().' /'.$request->path()
                            .' sin el permiso requerido ('.$permisos.').',
            'resultado' => 'denegado',
        ]);

        abort(403, 'No tienes permiso para acceder a esta seccion.');
    }
}
