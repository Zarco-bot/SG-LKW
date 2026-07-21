<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Permiso;
use App\Models\Rol;

/**
 * Escalada de privilegios al EDITAR roles (RolController). Un usuario con
 * 'roles.editar' no puede otorgar a un rol mas de lo que el mismo posee, ni
 * elevar alcance/privilegios sin autoridad. Todo se valida en el servidor y los
 * rechazos quedan auditados.
 */
class RolPermisoEdicionTest extends Fase0TestCase
{
    /** Crea un rol activo con permisos concretos. */
    private function rolCon(string $slug, array $permisos, string $alcance = 'sucursal'): Rol
    {
        $rol = Rol::create([
            'slug' => $slug, 'nombre' => ucfirst($slug), 'alcance' => $alcance,
            'es_sistema' => false, 'activo' => true,
        ]);
        $rol->permisos()->sync(Permiso::whereIn('slug', $permisos)->pluck('id'));

        return $rol;
    }

    /** IDs de permisos por slug (para el formulario). */
    private function ids(array $slugs): array
    {
        return Permiso::whereIn('slug', $slugs)->pluck('id')->all();
    }

    private function payload(Rol $rol, array $permisoSlugs, string $alcance = 'sucursal'): array
    {
        return [
            'nombre' => $rol->nombre,
            'alcance' => $alcance,
            'activo' => 1,
            'permisos' => $this->ids($permisoSlugs),
        ];
    }

    public function test_no_puede_agregar_un_permiso_que_el_actor_no_posee(): void
    {
        $this->rolCon('editor_roles', ['panel.ver', 'roles.ver', 'roles.editar']);
        $actor = $this->crearUsuario('editor_roles', 'LPZ');
        $objetivo = $this->rolCon('rol_objetivo', ['panel.ver']);

        // Intenta agregar usuarios.crear, que el actor NO tiene.
        $this->actingAs($actor)
            ->put("/admin/roles/{$objetivo->id}", $this->payload($objetivo, ['panel.ver', 'usuarios.crear']))
            ->assertSessionHas('error');

        $slugs = $objetivo->fresh()->permisos->pluck('slug')->all();
        $this->assertNotContains('usuarios.crear', $slugs);
        $this->assertDatabaseHas('auditoria', [
            'user_id' => $actor->id, 'accion' => Auditoria::ACCESO_DENEGADO, 'resultado' => 'denegado',
        ]);
    }

    public function test_no_puede_modificar_su_propio_rol_para_escalar(): void
    {
        // Actor con autoridad para otorgar nacional, pero editando SU PROPIO rol.
        $this->rolCon('editor_nac', ['panel.ver', 'roles.ver', 'roles.editar', 'privilegios.otorgar_nacional']);
        $actor = $this->crearUsuario('editor_nac', 'LPZ');
        $propio = $actor->rol;

        // Aunque podria otorgar nacional a otros, no puede elevar su propio rol.
        $this->actingAs($actor)
            ->put("/admin/roles/{$propio->id}", $this->payload($propio, ['panel.ver', 'roles.ver', 'roles.editar', 'privilegios.otorgar_nacional'], 'nacional'))
            ->assertSessionHas('error');

        $this->assertSame('sucursal', $propio->fresh()->alcance);
    }

    public function test_no_puede_convertir_un_rol_local_en_nacional_sin_autorizacion(): void
    {
        $this->rolCon('editor_roles', ['panel.ver', 'roles.ver', 'roles.editar']);
        $actor = $this->crearUsuario('editor_roles', 'LPZ');
        $objetivo = $this->rolCon('local_objetivo', ['panel.ver'], 'sucursal');

        $this->actingAs($actor)
            ->put("/admin/roles/{$objetivo->id}", $this->payload($objetivo, ['panel.ver'], 'nacional'))
            ->assertSessionHas('error');

        $this->assertSame('sucursal', $objetivo->fresh()->alcance);
        $this->assertDatabaseHas('auditoria', ['accion' => Auditoria::ACCESO_DENEGADO, 'user_id' => $actor->id]);
    }

    public function test_solo_superadmin_otorga_privilegios_especiales(): void
    {
        // El actor SI tiene otorgar_nacional, pero no es superadmin: no puede
        // concederlo a otro rol (privilegio especial).
        $this->rolCon('editor_nac', ['panel.ver', 'roles.ver', 'roles.editar', 'privilegios.otorgar_nacional']);
        $actor = $this->crearUsuario('editor_nac', 'LPZ');
        $objetivo = $this->rolCon('otro_rol', ['panel.ver']);

        $this->actingAs($actor)
            ->put("/admin/roles/{$objetivo->id}", $this->payload($objetivo, ['panel.ver', 'privilegios.otorgar_nacional']))
            ->assertSessionHas('error');

        $this->assertNotContains('privilegios.otorgar_nacional', $objetivo->fresh()->permisos->pluck('slug')->all());
    }

    public function test_superadmin_si_puede_hacer_cambios_autorizados(): void
    {
        $admin = $this->crearUsuario('superadmin', 'LPZ');
        $objetivo = $this->rolCon('rol_libre', ['panel.ver'], 'sucursal');

        $this->actingAs($admin)
            ->put("/admin/roles/{$objetivo->id}", $this->payload($objetivo, ['panel.ver', 'usuarios.crear', 'privilegios.otorgar_nacional'], 'nacional'))
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHas('success');

        $slugs = $objetivo->fresh()->permisos->pluck('slug')->all();
        $this->assertContains('usuarios.crear', $slugs);
        $this->assertContains('privilegios.otorgar_nacional', $slugs);
        $this->assertSame('nacional', $objetivo->fresh()->alcance);
    }

    public function test_actor_si_puede_agregar_un_permiso_que_posee(): void
    {
        // Cambio legitimo: agregar un permiso que el actor SI tiene.
        $this->rolCon('editor_amplio', ['panel.ver', 'roles.ver', 'roles.editar', 'sucursales.ver']);
        $actor = $this->crearUsuario('editor_amplio', 'LPZ');
        $objetivo = $this->rolCon('rol_receptor', ['panel.ver']);

        $this->actingAs($actor)
            ->put("/admin/roles/{$objetivo->id}", $this->payload($objetivo, ['panel.ver', 'sucursales.ver']))
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHas('success');

        $this->assertContains('sucursales.ver', $objetivo->fresh()->permisos->pluck('slug')->all());
    }
}
