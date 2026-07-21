<?php

namespace App\Http\Middleware;

use App\Models\Auditoria;
use App\Services\RegistroAuditoria;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Estado de la cuenta en cada peticion web autenticada.
 *
 * 1. Cuenta desactivada (o con borrado logico): cierra la sesion de inmediato,
 *    aunque siguiera viva de antes (invalidacion inmediata de sesiones).
 * 2. Cambio de contrasena obligatorio: redirige a la pantalla de cambio hasta
 *    que el usuario defina su nueva contrasena. Ocurre ANTES del selector de
 *    sucursal. Solo se permiten las rutas necesarias para cambiarla y salir.
 */
class VerificarEstadoCuenta
{
    /** Rutas permitidas mientras el cambio de contrasena este pendiente. */
    protected array $rutasCambio = [
        'password.cambio', 'password.cambio.guardar', 'logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user) {
            return $next($request);
        }

        if (! $user->activo || $user->trashed()) {
            RegistroAuditoria::registrar(Auditoria::ACCESO_DENEGADO, [
                'user' => $user,
                'descripcion' => 'Sesion terminada: la cuenta esta desactivada.',
                'resultado' => 'bloqueado',
            ]);

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->withErrors(['email' => 'Tu cuenta esta desactivada. Comunicate con el administrador.']);
        }

        if ($user->must_change_password
            && ! in_array($request->route()?->getName(), $this->rutasCambio, true)) {
            return redirect()->route('password.cambio');
        }

        return $next($request);
    }
}
