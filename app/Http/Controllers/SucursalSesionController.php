<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Sucursal;
use App\Services\RegistroAuditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Seleccion obligatoria de sucursal (flujo: Login -> Sucursal -> Mi trabajo).
 *
 * La sucursal activa se guarda SOLO en la sesion del servidor
 * (sucursal_activa_id). Ninguna consulta confia en un identificador enviado
 * por el navegador sin validarlo aqui contra las sucursales AUTORIZADAS del
 * usuario. El contexto nacional debe elegirse expresamente y es solo consulta.
 */
class SucursalSesionController extends Controller
{
    public function seleccionar(Request $request): mixed
    {
        $sucursales = $request->user()->sucursalesAutorizadas();

        // Si el usuario no tiene ninguna sucursal autorizada activa, no puede
        // operar: se le informa sin dejarlo en un limbo.
        return view('sucursal.seleccionar', [
            'sucursales' => $sucursales,
            'activa' => (int) session('sucursal_activa_id', 0),
        ]);
    }

    public function guardar(Request $request): RedirectResponse
    {
        if ($request->input('contexto') === 'nacional') {
            if (! $request->user()->esNacional()) {
                RegistroAuditoria::registrar(Auditoria::ACCESO_DENEGADO, [
                    'modulo' => 'sucursales', 'resultado' => 'denegado',
                    'descripcion' => 'Intento de entrar a la vista nacional sin alcance nacional.',
                ]);
                abort(403);
            }
            $request->session()->forget(['sucursal_activa_id', 'url.intended']);
            $request->session()->put('vista_nacional', true);
            RegistroAuditoria::registrar(Auditoria::SUCURSAL_SELECCIONADA, [
                'modulo' => 'sucursales', 'descripcion' => 'Vista nacional de solo consulta seleccionada.',
            ]);

            return redirect()->route('home');
        }
        $datos = $request->validate([
            'sucursal_id' => ['required', 'integer', Rule::exists('sucursales', 'id')],
        ]);

        $user = $request->user();
        $id = (int) $datos['sucursal_id'];

        $activa = Sucursal::activas()->whereKey($id)->exists();

        // Un usuario local que envie manualmente otra sucursal -> 403 auditado.
        if (! $activa || ! $user->puedeUsarSucursal($id)) {
            RegistroAuditoria::registrar(Auditoria::ACCESO_DENEGADO, [
                'user' => $user,
                'modulo' => 'sucursales',
                'descripcion' => "Intento de activar la sucursal #{$id} no autorizada o inactiva.",
                'resultado' => 'denegado',
                'sucursal_id' => $id,
            ]);
            abort(403, 'No puedes trabajar en esa sucursal.');
        }

        $request->session()->forget('vista_nacional');
        session(['sucursal_activa_id' => $id]);

        RegistroAuditoria::registrar(Auditoria::SUCURSAL_SELECCIONADA, [
            'user' => $user,
            'modulo' => 'sucursales',
            'descripcion' => 'Sucursal activa: '.Sucursal::find($id)?->nombre,
            'sucursal_id' => $id,
        ]);

        return redirect()->intended(route('home'));
    }
}
