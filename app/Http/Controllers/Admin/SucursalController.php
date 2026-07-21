<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Sucursal;
use App\Services\RegistroAuditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Sucursales. Las tres iniciales vienen del seeder. Aqui se actualizan sus
 * datos de contacto; no se eliminan si tienen usuarios activos.
 */
class SucursalController extends Controller
{
    public function index(): mixed
    {
        return view('admin.sucursales.index', [
            'sucursales' => Sucursal::withCount('usuarios')->orderBy('nombre')->get(),
        ]);
    }

    public function update(Request $request, Sucursal $sucursal): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'ciudad' => ['required', 'string', 'max:100'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'activo' => ['nullable', 'boolean'],
        ], [], ['nombre' => 'nombre', 'ciudad' => 'ciudad']);

        $activo = (bool) ($datos['activo'] ?? false);
        if (! $activo && $sucursal->tieneUsuariosActivos()) {
            return back()->with('error', "No puedes desactivar {$sucursal->nombre} mientras tenga usuarios activos.");
        }

        $antes = $sucursal->only(['nombre', 'ciudad', 'direccion', 'telefono', 'activo']);
        $sucursal->update($datos + ['activo' => $activo]);

        RegistroAuditoria::registrar(Auditoria::SUCURSAL_EDITADA, [
            'modulo' => 'sucursales',
            'descripcion' => "Sucursal actualizada: {$sucursal->nombre}",
            'datos_antes' => $antes,
            'datos_despues' => $sucursal->only(['nombre', 'ciudad', 'direccion', 'telefono', 'activo']),
        ]);

        return redirect()->route('admin.sucursales.index')->with('success', "Sucursal {$sucursal->nombre} actualizada.");
    }
}
