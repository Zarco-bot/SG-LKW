<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Auth\PasswordCambioController;
use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Rol;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\RegistroAuditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Administracion de usuarios, filtrada por la SUCURSAL ACTIVA de la sesion:
 * un administrador gestiona los usuarios de la sucursal en la que esta
 * trabajando. Para gestionar otra sucursal, la cambia desde la barra superior.
 * Esto materializa el aislamiento entre La Paz, Cochabamba y Santa Cruz.
 */
class UsuarioController extends Controller
{
    protected function sucursalActiva(): int
    {
        return (int) session('sucursal_activa_id');
    }

    public function index(Request $request): mixed
    {
        $activa = $this->sucursalActiva();

        $usuarios = User::with(['rol', 'sucursal'])
            ->whereIn('sucursal_id', $request->user()->sucursalesFiltro())
            ->when($request->filled('q'), function ($q) use ($request) {
                $t = '%'.$request->q.'%';
                $q->where(fn ($w) => $w->where('name', 'like', $t)->orWhere('email', 'like', $t));
            })
            ->when($request->filled('rol_id'), fn ($q) => $q->where('rol_id', $request->rol_id))
            ->when($request->estado === 'activos', fn ($q) => $q->where('activo', true))
            ->when($request->estado === 'inactivos', fn ($q) => $q->where('activo', false))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.usuarios.index', [
            'usuarios' => $usuarios,
            'roles' => Rol::orderBy('nombre')->get(),
            'sucursal' => Sucursal::find($activa),
        ]);
    }

    public function create(): mixed
    {
        return view('admin.usuarios.form', [
            'usuario' => new User,
            'roles' => Rol::activos()->orderBy('nombre')->get(),
            'sucursal' => Sucursal::find($this->sucursalActiva()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $this->validar($request);

        $tmp = null;
        if ($request->filled('password')) {
            $request->validate(['password' => ['confirmed', PasswordCambioController::politica()]]);
            $password = $request->password;
        } else {
            $tmp = $this->passwordTemporal();
            $password = $tmp;
        }

        $rol = Rol::findOrFail($datos['rol_id']);
        $alcance = ($datos['alcance'] ?? null) ?: null;

        // Guarda anti-escalada: el actor no puede asignar mas de lo que tiene.
        if ($negado = $this->autorizarAsignacion($request->user(), $rol, $alcance)) {
            return $negado;
        }

        // Aislamiento: el usuario nuevo pertenece a la sucursal activa.
        $usuario = User::create([
            'name' => $datos['name'],
            'email' => $datos['email'],
            'rol_id' => $rol->id,
            'sucursal_id' => $this->sucursalActiva(),
            'alcance' => $alcance,
            'password' => Hash::make($password),
            'activo' => true,
            'must_change_password' => true,
        ]);

        RegistroAuditoria::registrar(Auditoria::USUARIO_CREADO, [
            'modulo' => 'usuarios',
            'descripcion' => "Cuenta creada: {$usuario->email}",
            'datos_despues' => $this->resumen($usuario),
        ]);

        $msg = "Usuario {$usuario->name} creado.";
        if ($tmp) {
            session()->flash('password_temporal', $tmp);
            $msg .= ' Entrega la contrasena temporal de forma segura; debera cambiarla al entrar.';
        }

        return redirect()->route('admin.usuarios.index')->with('success', $msg);
    }

    public function edit(User $usuario): mixed
    {
        $this->verificarSucursal($usuario);
        $this->verificarAutoridad($usuario);

        return view('admin.usuarios.form', [
            'usuario' => $usuario->load(['rol', 'sucursal']),
            'roles' => Rol::activos()->orderBy('nombre')->get(),
            'sucursal' => $usuario->sucursal,
        ]);
    }

    public function update(Request $request, User $usuario): RedirectResponse
    {
        $this->verificarSucursal($usuario);
        $this->verificarAutoridad($usuario);
        $datos = $this->validar($request, $usuario);
        $antes = $this->resumen($usuario);

        if ($usuario->id === $request->user()->id && (int) $datos['rol_id'] !== (int) $usuario->rol_id) {
            return back()->with('error', 'No puedes cambiar tu propio rol.')->withInput();
        }
        if ($this->esUltimoSuperadmin($usuario) && ! Rol::find($datos['rol_id'])?->esSuperadmin()) {
            return back()->with('error', 'No puedes quitar el rol al ultimo superadministrador activo.')->withInput();
        }

        $cambioRol = (int) $usuario->rol_id !== (int) $datos['rol_id'];
        $rol = Rol::findOrFail($datos['rol_id']);
        $alcance = ($datos['alcance'] ?? null) ?: null;

        // Guarda anti-escalada: el actor no puede otorgar (ni via edicion) un rol
        // o un alcance que exceda su propia autoridad. Se comprueba SIEMPRE con el
        // resultado de la edicion, para que no se use editar como via indirecta.
        if ($negado = $this->autorizarAsignacion($request->user(), $rol, $alcance)) {
            return $negado;
        }

        $usuario->update([
            'name' => $datos['name'],
            'email' => $datos['email'],
            'rol_id' => $rol->id,
            'alcance' => $alcance,
        ]);

        RegistroAuditoria::registrar($cambioRol ? Auditoria::CAMBIO_ROL : Auditoria::USUARIO_EDITADO, [
            'modulo' => 'usuarios',
            'descripcion' => ($cambioRol ? 'Cambio de rol de ' : 'Datos actualizados de ').$usuario->email,
            'datos_antes' => $antes,
            'datos_despues' => $this->resumen($usuario->fresh(['rol', 'sucursal'])),
        ]);

        return redirect()->route('admin.usuarios.index')->with('success', "Usuario {$usuario->name} actualizado.");
    }

    public function toggleActivo(Request $request, User $usuario): RedirectResponse
    {
        $this->verificarSucursal($usuario);
        $this->verificarAutoridad($usuario);

        if ($usuario->id === $request->user()->id) {
            return back()->with('error', 'No puedes desactivar tu propia cuenta.');
        }
        if ($usuario->activo && $this->esUltimoSuperadmin($usuario)) {
            return back()->with('error', 'No puedes desactivar al ultimo superadministrador activo.');
        }

        $usuario->update(['activo' => ! $usuario->activo]);

        RegistroAuditoria::registrar(
            $usuario->activo ? Auditoria::USUARIO_ACTIVADO : Auditoria::USUARIO_DESACTIVADO,
            ['modulo' => 'usuarios', 'descripcion' => ($usuario->activo ? 'Activacion' : 'Desactivacion')." de {$usuario->email}"]
        );

        return back()->with('success', "La cuenta de {$usuario->name} ahora esta ".($usuario->activo ? 'activa' : 'desactivada').'.');
    }

    public function resetPassword(User $usuario): RedirectResponse
    {
        $this->verificarSucursal($usuario);
        $this->verificarAutoridad($usuario);

        $tmp = $this->passwordTemporal();
        $usuario->update(['password' => Hash::make($tmp), 'must_change_password' => true]);

        RegistroAuditoria::registrar(Auditoria::PASSWORD_RESET, [
            'modulo' => 'usuarios',
            'descripcion' => "Restablecimiento administrativo de contrasena para {$usuario->email}",
        ]);

        return back()->with('success', "Contrasena de {$usuario->name} restablecida.")
            ->with('password_temporal', $tmp);
    }

    // ==================== auxiliares ====================

    protected function validar(Request $request, ?User $usuario = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($usuario?->id)->withoutTrashed()],
            'rol_id' => ['required', Rule::exists('roles', 'id')],
            'alcance' => ['nullable', Rule::in(['sucursal', 'nacional'])],
        ], [], ['name' => 'nombre', 'rol_id' => 'rol']);
    }

    /** Un admin solo gestiona usuarios de la sucursal en la que trabaja. */
    protected function verificarSucursal(User $usuario): void
    {
        if ((int) $usuario->sucursal_id !== $this->sucursalActiva()) {
            abort(404);
        }
    }

    protected function verificarAutoridad(User $usuario): void
    {
        if (! request()->user()->puedeAdministrarUsuario($usuario)) {
            RegistroAuditoria::registrar(Auditoria::ACCESO_DENEGADO, [
                'modulo' => 'usuarios', 'resultado' => 'denegado',
                'descripcion' => 'Intento de administrar una cuenta con autoridad superior.',
            ]);
            abort(403, 'No puedes administrar una cuenta con autoridad superior a la tuya.');
        }
    }

    /**
     * Verificacion server-side contra la escalada de privilegios. Devuelve una
     * respuesta de rechazo (auditada) si el actor no puede asignar ese rol o ese
     * alcance; null si la asignacion es legitima. Se aplica en crear y editar,
     * de modo que escribir la URL o enviar el formulario a mano no la evita.
     */
    protected function autorizarAsignacion(User $actor, Rol $rol, ?string $alcance): ?RedirectResponse
    {
        if (! $actor->puedeAsignarRol($rol)) {
            RegistroAuditoria::registrar(Auditoria::ACCESO_DENEGADO, [
                'user' => $actor,
                'modulo' => 'usuarios',
                'descripcion' => "Intento de asignar el rol '{$rol->slug}' sin autoridad suficiente.",
                'resultado' => 'denegado',
            ]);

            $motivo = ! $rol->activo
                ? 'No puedes asignar un rol inactivo.'
                : ($rol->slug === 'superadmin'
                    ? 'Solo un superadministrador puede asignar el rol Superadministrador.'
                    : 'No puedes asignar un rol con mas privilegios que los tuyos.');

            return back()->with('error', $motivo)->withInput();
        }

        if (! $actor->puedeAsignarAlcance($alcance, $rol)) {
            RegistroAuditoria::registrar(Auditoria::ACCESO_DENEGADO, [
                'user' => $actor,
                'modulo' => 'usuarios',
                'descripcion' => 'Intento de otorgar alcance nacional sin autoridad expresa.',
                'resultado' => 'denegado',
            ]);

            return back()->with('error', 'No estas autorizado a otorgar alcance nacional.')->withInput();
        }

        return null;
    }

    protected function esUltimoSuperadmin(User $usuario): bool
    {
        if (! $usuario->esSuperadmin()) {
            return false;
        }

        return User::where('activo', true)
            ->whereHas('rol', fn ($q) => $q->where('slug', 'superadmin'))
            ->count() <= 1;
    }

    protected function passwordTemporal(): string
    {
        return Str::upper(Str::random(4)).'-'.random_int(1000, 9999).'-'.Str::lower(Str::random(4));
    }

    protected function resumen(User $u): array
    {
        return [
            'nombre' => $u->name,
            'email' => $u->email,
            'rol' => $u->rol?->nombre,
            'sucursal' => $u->sucursal?->nombre,
            'alcance' => $u->alcanceEfectivo(),
            'activo' => (bool) $u->activo,
        ];
    }
}
