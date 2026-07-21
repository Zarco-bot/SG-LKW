<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Services\RegistroAuditoria;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Recuperacion de contrasena por enlace (broker estandar de Laravel).
 * Los mensajes son genericos para no revelar que cuentas existen.
 */
class PasswordRecuperacionController extends Controller
{
    public function solicitar(): mixed
    {
        return view('auth.recuperar');
    }

    public function enviarEnlace(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']], [], ['email' => 'correo']);

        Password::sendResetLink($request->only('email'));

        // Respuesta identica exista o no el correo.
        return back()->with('success',
            'Si el correo esta registrado, te enviamos un enlace para restablecer tu contrasena.');
    }

    public function mostrarFormulario(Request $request, string $token): mixed
    {
        return view('auth.restablecer', ['token' => $token, 'email' => $request->email]);
    }

    public function restablecer(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordCambioController::politica()],
        ], [], ['email' => 'correo', 'password' => 'nueva contrasena']);

        $estado = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                    'must_change_password' => false,
                ])->save();

                event(new PasswordReset($user));

                RegistroAuditoria::registrar(Auditoria::PASSWORD_RESET, [
                    'user' => $user,
                    'descripcion' => 'Contrasena restablecida mediante enlace de recuperacion.',
                ]);
            }
        );

        return $estado === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('success', 'Tu contrasena fue restablecida. Ya puedes iniciar sesion.')
            : back()->withErrors(['email' => 'El enlace no es valido o ya vencio.']);
    }
}
