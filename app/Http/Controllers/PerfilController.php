<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Auth\PasswordCambioController;
use App\Models\Auditoria;
use App\Services\RegistroAuditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Perfil del usuario y cambio voluntario de contrasena.
 */
class PerfilController extends Controller
{
    public function mostrar(Request $request): mixed
    {
        return view('perfil.index', ['user' => $request->user()]);
    }

    public function actualizarPassword(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', PasswordCambioController::politica()],
        ], [], [
            'current_password' => 'contrasena actual',
            'password' => 'nueva contrasena',
        ]);

        $user = $request->user();
        $user->forceFill(['password' => Hash::make($request->password)])->save();

        RegistroAuditoria::registrar(Auditoria::PASSWORD_RESET, [
            'user' => $user,
            'descripcion' => 'El usuario cambio su propia contrasena desde el perfil.',
        ]);

        return back()->with('success', 'Tu contrasena se actualizo correctamente.');
    }
}
