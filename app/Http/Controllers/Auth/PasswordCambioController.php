<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Services\RegistroAuditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/**
 * Cambio obligatorio de contrasena en el primer ingreso (o tras un
 * restablecimiento administrativo). Ocurre ANTES del selector de sucursal.
 */
class PasswordCambioController extends Controller
{
    public function mostrar(): mixed
    {
        return view('auth.cambio-password');
    }

    public function guardar(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', $this->politica()],
        ], [], [
            'current_password' => 'contrasena actual',
            'password' => 'nueva contrasena',
        ]);

        $user = $request->user();
        $user->forceFill([
            'password' => Hash::make($request->password),
            'must_change_password' => false,
        ])->save();

        RegistroAuditoria::registrar(Auditoria::PASSWORD_RESET, [
            'user' => $user,
            'descripcion' => 'El usuario cambio su contrasena obligatoria del primer ingreso.',
        ]);

        return redirect()->route('sucursal.seleccionar')
            ->with('success', 'Tu contrasena se actualizo. Ahora elige tu sucursal.');
    }

    /** Politica de contrasenas (tambien centralizada en config/lkw.php). */
    public static function politica(): Password
    {
        return Password::min(config('lkw.password.min', 10))
            ->letters()
            ->mixedCase()
            ->numbers();
    }
}
