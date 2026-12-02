<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use App\Services\RegistroAuditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Roles y permisos dinamicos. Se pueden crear roles nuevos y editar su matriz
 * de permisos sin reprogramar. Toda la autorizacion se valida EN EL SERVIDOR:
 * un usuario con 'roles.editar' NUNCA puede otorgar (a un rol) mas de lo que el
 * mismo posee, ni elevar alcance/privilegios sin autoridad expresa. Ocultar
 * opciones en el formulario es solo cosmetico. Los roles de sistema no se editan.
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

        // Otorgar alcance nacional (incluso a un rol nuevo) exige autoridad expresa.
        if ($datos['alcance'] === 'nacional' && ! $request->user()->puedeOtorgarAlcanceNacional()) {
            return $this->rechazar($request->user(), 'roles',
                'Intento de crear un rol de alcance nacional sin autoridad.',
                'No tienes autoridad para crear un rol de alcance nacional.');
        }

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
        $rol->load('permisos');

        if ($rol->es_sistema && ! $request->user()->esSuperadmin()) {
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

        $idsSolicitados = array_map('intval', $datos['permisos'] ?? []);
        $slugsResultantes = Permiso::whereIn('id', $idsSolicitados)->pluck('slug')->all();

        // ---- Autorizacion server-side (previene la escalada de privilegios) ----
        if ($motivo = $this->autorizarEdicionRol($request->user(), $rol, $slugsResultantes, $datos['alcance'])) {
            return $this->rechazar($request->user(), 'roles',
                "Intento rechazado de modificar el rol {$rol->nombre}: {$motivo}", $motivo);
        }

        $antes = [
            'nombre' => $rol->nombre,
            'alcance' => $rol->alcance,
            'activo' => (bool) $rol->activo,
            'permisos' => $rol->permisos->pluck('slug')->sort()->values()->all(),
        ];

        // Rol y matriz de permisos se actualizan en una sola transaccion.
        DB::transaction(function () use ($rol, $datos, $idsSolicitados) {
            $rol->update([
                'nombre' => $datos['nombre'],
                'descripcion' => $datos['descripcion'] ?? null,
                'alcance' => $datos['alcance'],
                'activo' => (bool) ($datos['activo'] ?? false),
            ]);
            $rol->permisos()->sync($idsSolicitados);
        });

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

    /**
     * Reglas de autoridad al editar un rol. Devuelve el motivo del rechazo o
     * null si la operacion esta permitida. El superadministrador pasa todo
     * (los roles de sistema ya se bloquean antes de llegar aqui).
     */
    private function autorizarEdicionRol(User $actor, Rol $rol, array $slugsResultantes, string $alcanceResultante): ?string
    {
        if ($actor->esSuperadmin()) {
            return null;
        }

        $actorPerms = $actor->permisosEfectivos();
        $previos = $rol->permisos->pluck('slug')->all();
        if (! empty(array_diff($previos, $actorPerms))
            || ($rol->alcance === 'nacional' && ! $actor->esNacional())) {
            return 'No puedes modificar un rol con autoridad superior a la tuya.';
        }
        $agregados = array_values(array_diff($slugsResultantes, $previos));

        // 1. No se pueden AGREGAR permisos que el actor no posee.
        $sinAutoridad = array_diff($agregados, $actorPerms);
        if (! empty($sinAutoridad)) {
            return 'No puedes agregar a un rol permisos que tu mismo no posees ('.implode(', ', $sinAutoridad).').';
        }

        // 2. Privilegios especiales (privilegios.*) solo los concede el superadministrador.
        foreach ($agregados as $slug) {
            if (str_starts_with($slug, 'privilegios.')) {
                return 'Solo el superadministrador puede otorgar privilegios especiales.';
            }
        }

        // 3. Otorgar alcance nacional exige autoridad expresa.
        if ($alcanceResultante === 'nacional' && $rol->alcance !== 'nacional' && ! $actor->puedeOtorgarAlcanceNacional()) {
            return 'No tienes autoridad para otorgar alcance nacional a un rol.';
        }

        // 4. Un usuario no puede aumentar los privilegios de su PROPIO rol.
        if ($rol->id === $actor->rol_id) {
            if (! empty($agregados)) {
                return 'No puedes aumentar los permisos de tu propio rol.';
            }
            if ($alcanceResultante === 'nacional' && $rol->alcance !== 'nacional') {
                return 'No puedes elevar el alcance de tu propio rol.';
            }
        }

        return null;
    }

    /** Audita un intento denegado y vuelve con el mensaje de error. */
    private function rechazar(User $actor, string $modulo, string $descripcion, string $mensaje): RedirectResponse
    {
        RegistroAuditoria::registrar(Auditoria::ACCESO_DENEGADO, [
            'user' => $actor,
            'modulo' => $modulo,
            'descripcion' => $descripcion,
            'resultado' => 'denegado',
        ]);

        return back()->with('error', $mensaje)->withInput();
    }
}
