<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Permiso;
use App\Models\Rol;

/**
 * Autorizacion en el servidor, permisos dinamicos y granulares, 403 auditado.
 */
class PermisosTest extends Fase0TestCase
{
    public function test_visitante_sin_sesion_va_al_login(): void
    {
        $this->get('/admin/usuarios')->assertRedirect(route('login'));
        $this->get('/home')->assertRedirect(route('login'));
    }

    public function test_url_directa_sin_permiso_da_403_y_se_audita(): void
    {
        $tecnico = $this->crearUsuario('tecnico', 'CBB');   // no tiene usuarios.ver

        $this->actingAs($tecnico)->get('/admin/usuarios')->assertForbidden();

        $this->assertDatabaseHas('auditoria', [
            'user_id' => $tecnico->id, 'accion' => Auditoria::ACCESO_DENEGADO, 'resultado' => 'denegado',
        ]);
    }

    public function test_superadmin_accede_a_toda_la_administracion(): void
    {
        $admin = $this->crearUsuario('superadmin');
        foreach (['/admin/usuarios', '/admin/roles', '/admin/sucursales', '/admin/auditoria'] as $ruta) {
            $this->actingAs($admin)->get($ruta)->assertOk();
        }
    }

    public function test_permisos_granulares_por_accion(): void
    {
        // RRHH puede ver usuarios pero no crearlos.
        $rrhh = $this->crearUsuario('rrhh');
        $this->actingAs($rrhh)->get('/admin/usuarios')->assertOk();
        $this->actingAs($rrhh)->get('/admin/usuarios/crear')->assertForbidden();
    }

    public function test_el_menu_solo_muestra_lo_autorizado(): void
    {
        $consulta = $this->crearUsuario('consulta');
        $html = $this->actingAs($consulta)->get('/home');
        $html->assertOk()->assertDontSee(route('admin.usuarios.index'));
    }

    public function test_roles_ampliables_sin_reprogramar(): void
    {
        // Se crea un rol nuevo por datos (como la pantalla de roles) y funciona.
        $rol = Rol::create(['slug' => 'auditor_ext', 'nombre' => 'Auditor Externo', 'alcance' => 'nacional', 'activo' => true]);
        $rol->permisos()->sync(Permiso::where('slug', 'auditoria.ver')->pluck('id'));

        $auditor = $this->crearUsuario('superadmin');
        $auditor->update(['rol_id' => $rol->id]);
        $auditor = $auditor->fresh();

        $this->actingAs($auditor)->get('/admin/auditoria')->assertOk();
        $this->actingAs($auditor)->get('/admin/usuarios')->assertForbidden();
    }

    public function test_gate_dinamico(): void
    {
        $ventas = $this->crearUsuario('ventas_repuestos');
        $this->assertTrue($ventas->tienePermiso('panel.ver'));
        $this->assertFalse($ventas->tienePermiso('usuarios.crear'));
        $this->assertFalse($ventas->tienePermiso('auditoria.ver'));
    }
}
