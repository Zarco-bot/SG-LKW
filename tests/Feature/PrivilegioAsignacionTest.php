<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;

/**
 * Escalada de privilegios: un administrador de usuarios NUNCA puede otorgar mas
 * de lo que el mismo posee. Todas las reglas se comprueban EN EL SERVIDOR, de
 * modo que enviar el formulario a mano o escribir la URL no las evita.
 */
class PrivilegioAsignacionTest extends Fase0TestCase
{
    /** Crea un rol activo con permisos concretos (para armar escenarios). */
    private function rolCon(string $slug, array $permisos, string $alcance = 'sucursal', bool $activo = true): Rol
    {
        $rol = Rol::create([
            'slug' => $slug, 'nombre' => ucfirst($slug), 'alcance' => $alcance,
            'es_sistema' => false, 'activo' => $activo,
        ]);
        $rol->permisos()->sync(Permiso::whereIn('slug', $permisos)->pluck('id'));

        return $rol;
    }

    public function test_jefe_administrativo_no_puede_crear_superadministrador(): void
    {
        $jefe = $this->crearUsuario('jefe_administrativo', 'LPZ');

        $this->actingAs($jefe)->post('/admin/usuarios', [
            'name' => 'Intruso', 'email' => 'intruso@lkw.test',
            'rol_id' => $this->rol('superadmin')->id,
        ])->assertSessionHas('error');

        $this->assertNull(User::where('email', 'intruso@lkw.test')->first());
        $this->assertDatabaseHas('auditoria', [
            'user_id' => $jefe->id, 'accion' => Auditoria::ACCESO_DENEGADO, 'resultado' => 'denegado',
        ]);
    }

    public function test_jefe_administrativo_no_puede_otorgar_alcance_nacional(): void
    {
        $jefe = $this->crearUsuario('jefe_administrativo', 'LPZ');

        // rol permitido (subset) pero alcance nacional explicito -> rechazado.
        $this->actingAs($jefe)->post('/admin/usuarios', [
            'name' => 'ConNacional', 'email' => 'connacional@lkw.test',
            'rol_id' => $this->rol('tecnico')->id, 'alcance' => 'nacional',
        ])->assertSessionHas('error');

        $this->assertNull(User::where('email', 'connacional@lkw.test')->first());
    }

    public function test_no_se_puede_asignar_un_rol_superior_al_propio(): void
    {
        $jefe = $this->crearUsuario('jefe_administrativo', 'LPZ');
        // rol de sucursal (no nacional) pero con un permiso que el jefe NO tiene.
        $superior = $this->rolCon('supervisor_roles', ['panel.ver', 'roles.crear'], 'sucursal');

        $this->actingAs($jefe)->post('/admin/usuarios', [
            'name' => 'Escalado', 'email' => 'escalado@lkw.test', 'rol_id' => $superior->id,
        ])->assertSessionHas('error');

        $this->assertNull(User::where('email', 'escalado@lkw.test')->first());
        $this->assertDatabaseHas('auditoria', ['accion' => Auditoria::ACCESO_DENEGADO, 'user_id' => $jefe->id]);
    }

    public function test_superadministrador_si_asigna_un_rol_permitido(): void
    {
        $admin = $this->crearUsuario('superadmin', 'LPZ');

        $this->actingAs($admin)->post('/admin/usuarios', [
            'name' => 'Tecnico Nuevo', 'email' => 'tec@lkw.test', 'rol_id' => $this->rol('tecnico')->id,
        ])->assertRedirect(route('admin.usuarios.index'))->assertSessionHas('success');

        $this->assertSame('tecnico', User::where('email', 'tec@lkw.test')->first()->rol->slug);
    }

    public function test_no_se_puede_asignar_un_rol_inactivo(): void
    {
        $admin = $this->crearUsuario('superadmin', 'LPZ');
        // 'cliente' es un rol inactivo del seeder: ni siquiera el superadmin lo asigna.
        $this->actingAs($admin)->post('/admin/usuarios', [
            'name' => 'X', 'email' => 'inactivo@lkw.test', 'rol_id' => $this->rol('cliente')->id,
        ])->assertSessionHas('error');

        $this->assertNull(User::where('email', 'inactivo@lkw.test')->first());
    }

    public function test_el_ultimo_superadministrador_sigue_protegido(): void
    {
        User::where('email', 'admin@lkw.local')->update(['activo' => false]);
        $admin = $this->crearUsuario('superadmin', 'LPZ');

        $this->actingAs($admin)->put("/admin/usuarios/{$admin->id}", [
            'name' => $admin->name, 'email' => $admin->email, 'rol_id' => $this->rol('consulta')->id,
        ])->assertSessionHas('error');

        $this->assertSame('superadmin', $admin->fresh()->rol->slug);
    }

    public function test_editar_no_permite_escalar_indirectamente(): void
    {
        $jefe = $this->crearUsuario('jefe_administrativo', 'LPZ');
        $target = $this->crearUsuario('tecnico', 'LPZ');

        // Intento de convertir a un tecnico en superadmin via la edicion -> rechazado.
        $this->actingAs($jefe)->put("/admin/usuarios/{$target->id}", [
            'name' => $target->name, 'email' => $target->email, 'rol_id' => $this->rol('superadmin')->id,
        ])->assertSessionHas('error');

        $this->assertSame('tecnico', $target->fresh()->rol->slug);
        $this->assertDatabaseHas('auditoria', ['accion' => Auditoria::ACCESO_DENEGADO, 'user_id' => $jefe->id]);
    }

    public function test_autoridad_expresa_si_puede_otorgar_nacional(): void
    {
        // Un rol con permiso de crear usuarios Y el privilegio de otorgar nacional.
        $rolAutoridad = $this->rolCon('autoridad', ['panel.ver', 'usuarios.ver', 'usuarios.crear', 'privilegios.otorgar_nacional'], 'nacional');
        $actor = $this->crearUsuario('superadmin', 'LPZ'); // plantilla
        $actor->update(['rol_id' => $rolAutoridad->id, 'alcance' => 'nacional']);
        $actor = $actor->fresh();

        $this->actingAs($actor)->post('/admin/usuarios', [
            'name' => 'Nacional OK', 'email' => 'nacok@lkw.test',
            'rol_id' => $this->rol('tecnico')->id, 'alcance' => 'nacional',
        ])->assertRedirect(route('admin.usuarios.index'))->assertSessionHas('success');

        $this->assertSame('nacional', User::where('email', 'nacok@lkw.test')->first()->alcance);
    }
}
