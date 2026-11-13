<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Inicio y cierre de sesion. Endurecido:
 * - Bloqueo temporal tras N intentos fallidos (por correo + IP), configurable.
 * - Solo cuentas activas pueden autenticarse (mensaje generico, no filtra
 *   que cuentas existen).
 * - La sesion se regenera al entrar (anti-fijacion de sesion).
 * - Todos los eventos quedan en la bitacora (AuditoriaEventosAuth).
 * Registro publico deshabilitado: no hay rutas de registro.
 */
class LoginController extends Controller
{
    public function mostrar(): mixed
    {
        return view('auth.login');
    }

    public function ingresar(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ], [], ['email' => 'correo', 'password' => 'contrasena']);

        $this->verificarBloqueo($request);

        // 'activo' => true en las credenciales: una cuenta desactivada recibe
        // el mismo resultado que una contrasena incorrecta.
        $ok = Auth::attempt(
            ['email' => $datos['email'], 'password' => $datos['password'], 'activo' => true],
            $request->boolean('remember')
        );

        if (! $ok) {
            RateLimiter::hit($this->clave($request), config('lkw.auth.bloqueo_minutos') * 60);

            throw ValidationException::withMessages([
                'email' => 'El correo o la contrasena no son correctos.',
            ]);
        }

        RateLimiter::clear($this->clave($request));
        $request->session()->regenerate();
        // Cada inicio de sesion vuelve a exigir elegir sucursal conscientemente.
        $request->session()->forget(['sucursal_activa_id', 'vista_nacional']);

        return redirect()->intended(route('sucursal.seleccionar'));
    }

    public function salir(Request $request): RedirectResponse
    {
        // Al cerrar sesion se elimina el contexto de sucursal.
        $request->session()->forget(['sucursal_activa_id', 'vista_nacional']);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    // ==================== bloqueo temporal ====================

    protected function verificarBloqueo(Request $request): void
    {
        $max = config('lkw.auth.max_intentos');

        if (! RateLimiter::tooManyAttempts($this->clave($request), $max)) {
            return;
        }

        event(new Lockout($request));

        $segundos = RateLimiter::availableIn($this->clave($request));

        throw ValidationException::withMessages([
            'email' => "Demasiados intentos fallidos. Intenta de nuevo en {$this->enMinutos($segundos)}.",
        ]);
    }

    protected function clave(Request $request): string
    {
        return Str::transliterate(Str::lower($request->input('email')).'|'.$request->ip());
    }

    protected function enMinutos(int $segundos): string
    {
        $min = (int) ceil($segundos / 60);

        return $min <= 1 ? 'un minuto' : "{$min} minutos";
    }
}
