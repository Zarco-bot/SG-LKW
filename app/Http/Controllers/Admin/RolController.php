<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Permiso;
use App\Models\Rol;
use App\Services\RegistroAuditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Roles y permisos dinamicos. Se pueden crear roles nuevos y editar su matriz
 * de permisos sin reprogramar. El rol de sistema (superadmin) no se edita.
 */
class RolController extends Controller
{
    public function index(): mixed
    {
        return view('admin.roles.index', [
            'roles' => Rol::withCount(['usuarios', 'permisos'])->orderBy('nombre')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'alcance' => ['required', Rule::in(['sucursal', 'nacional'])],
        ], [], ['nombre' => 'nombre']);

        $slug = Str::slug($datos['nombre'], '_');
        if (Rol::withTrashed()->where('slug', $slug)->exists()) {
            return back()->with('error', 'Ya existe un rol con ese nombre.')->withInput();
        }

        $rol = Rol::create($datos + ['slug' => $slug, 'es_sistema' => false, 'activo' => true]);

        RegistroAuditoria::registrar(Auditoria::ROL_CREADO, [
            'modulo' => 'roles',
            'descripcion' => "Rol creado: {$rol->nombre}",
            'datos_despues' => ['nombre' => $rol->nombre, 'alcance' => $rol->alcance],
        ]);

        return redirect()->route('admin.roles.edit', $rol)->with('success', "Rol {$rol->nombre} creado. Marca sus permisos.");
    }

    public function edit(Rol $rol): mixed
    {
        return view('admin.roles.edit', [
            'rol' => $rol->load('permisos'),
            'permisos' => Permiso::orderBy('modulo')->orderBy('accion')->get()->groupBy('modulo'),
        ]);
    }

    public function update(Request $request, Rol $rol): RedirectResponse
    {
        if ($rol->es_sistema) {
            return back()->with('error', "El rol {$rol->nombre} es de sistema y no puede modificarse.");
        }

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'alcance' => ['required', Rule::in(['sucursal', 'nacional'])],
            'activo' => ['nullable', 'boolean'],
            'permisos' => ['nullable', 'array'],
            'permisos.*' => ['integer', Rule::exists('permisos', 'id')],
        ], [], ['nombre' => 'nombre']);

        $antes = [
            'nombre' => $rol->nombre,
            'alcance' => $rol->alcance,
            'activo' => (bool) $rol->activo,
            'permisos' => $rol->permisos->pluck('slug')->sort()->values()->all(),
        ];

        $rol->update([
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'] ?? null,
            'alcance' => $datos['alcance'],
            'activo' => (bool) ($datos['activo'] ?? false),
        ]);
        $rol->permisos()->sync($datos['permisos'] ?? []);

        RegistroAuditoria::registrar(Auditoria::ROL_EDITADO, [
            'modulo' => 'roles',
            'descripcion' => "Rol modificado: {$rol->nombre}",
            'datos_antes' => $antes,
            'datos_despues' => [
                'nombre' => $rol->nombre,
                'alcance' => $rol->alcance,
                'activo' => (bool) $rol->activo,
                'permisos' => $rol->fresh('permisos')->permisos->pluck('slug')->sort()->values()->all(),
            ],
        ]);

        return redirect()->route('admin.roles.index')->with('success', "Rol {$rol->nombre} actualizado.");
    }
}
