<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\User;

/**
 * Gestion administrativa de usuarios, aislamiento por sucursal activa,
 * protecciones y auditoria con valores anteriores y nuevos.
 */
class AdminUsuariosTest extends Fase0TestCase
{
    public function test_crear_usuario_usa_la_sucursal_activa(): void
    {
        $admin = $this->crearUsuario('superadmin', 'SCZ'); // trabajando en Santa Cruz

        $this->actingAs($admin)->post('/admin/usuarios', [
            'name' => 'Nuevo Tecnico', 'email' => 'nuevo@lkw.test', 'rol_id' => $this->rol('tecnico')->id,
        ])->assertRedirect(route('admin.usuarios.index'))->assertSessionHas('password_temporal');

        $nuevo = User::where('email', 'nuevo@lkw.test')->first();
        $this->assertNotNull($nuevo);
        $this->assertSame('SCZ', $nuevo->sucursal->codigo);   // heredo la sucursal activa
        $this->assertTrue((bool) $nuevo->must_change_password);
        $this->assertDatabaseHas('auditoria', ['accion' => Auditoria::USUARIO_CREADO, 'user_id' => $admin->id]);
    }

    public function test_no_gestiona_usuarios_de_otra_sucursal(): void
    {
        $admin = $this->crearUsuario('superadmin', 'LPZ');
        $ajeno = $this->crearUsuario('tecnico', 'CBB');

        // La cuenta de Cochabamba no existe para el admin que trabaja en La Paz.
        $this->actingAs($admin)->get("/admin/usuarios/{$ajeno->id}/editar")->assertNotFound();
        $this->actingAs($admin)->put("/admin/usuarios/{$ajeno->id}", [
            'name' => 'x', 'email' => $ajeno->email, 'rol_id' => $ajeno->rol_id,
        ])->assertNotFound();
    }

    public function test_cambio_de_rol_guarda_antes_y_despues(): void
    {
        $admin = $this->crearUsuario('superadmin', 'LPZ');
        $u = $this->crearUsuario('tecnico', 'LPZ');

        $this->actingAs($admin)->put("/admin/usuarios/{$u->id}", [
            'name' => $u->name, 'email' => $u->email, 'rol_id' => $this->rol('jefe_taller')->id,
        ])->assertRedirect(route('admin.usuarios.index'));

        $this->assertSame('jefe_taller', $u->fresh()->rol->slug);
        $reg = Auditoria::where('accion', Auditoria::CAMBIO_ROL)->latest('id')->first();
        $this->assertNotNull($reg);
        $this->assertSame('Tecnico', $reg->datos_antes['rol']);
        $this->assertSame('Jefe de Taller', $reg->datos_despues['rol']);
    }

    public function test_desactivar_impide_login_y_se_audita(): void
    {
        $admin = $this->crearUsuario('superadmin', 'LPZ');
        $u = $this->crearUsuario('consulta', 'LPZ');

        $this->actingAs($admin)->post("/admin/usuarios/{$u->id}/estado")->assertRedirect();
        $this->assertFalse((bool) $u->fresh()->activo);
        $this->assertDatabaseHas('auditoria', ['accion' => Auditoria::USUARIO_DESACTIVADO]);

        $this->post('/logout');
        $this->post('/login', ['email' => $u->email, 'password' => 'Secreta.Segura123']);
        $this->assertGuest();
    }

    public function test_no_puede_desactivarse_a_si_mismo(): void
    {
        $admin = $this->crearUsuario('superadmin', 'LPZ');
        $this->actingAs($admin)->post("/admin/usuarios/{$admin->id}/estado")->assertSessionHas('error');
        $this->assertTrue((bool) $admin->fresh()->activo);
    }

    public function test_protege_al_ultimo_superadmin(): void
    {
        // Desactivamos el admin del seed para que el de prueba sea el ultimo.
        User::where('email', 'admin@lkw.local')->update(['activo' => false]);
        $admin = $this->crearUsuario('superadmin', 'LPZ');

        $this->actingAs($admin)->put("/admin/usuarios/{$admin->id}", [
            'name' => $admin->name, 'email' => $admin->email, 'rol_id' => $this->rol('consulta')->id,
        ])->assertSessionHas('error');

        $this->assertSame('superadmin', $admin->fresh()->rol->slug);
    }

    public function test_reset_administrativo_de_password(): void
    {
        $admin = $this->crearUsuario('superadmin', 'LPZ');
        $u = $this->crearUsuario('tecnico', 'LPZ');
        $hash = $u->password;

        $this->actingAs($admin)->post("/admin/usuarios/{$u->id}/reset")->assertSessionHas('password_temporal');
        $u = $u->fresh();
        $this->assertNotSame($hash, $u->password);
        $this->assertTrue((bool) $u->must_change_password);
        $this->assertDatabaseHas('auditoria', ['accion' => Auditoria::PASSWORD_RESET, 'user_id' => $admin->id]);
    }

    public function test_validacion_de_entradas_invalidas(): void
    {
        $admin = $this->crearUsuario('superadmin', 'LPZ');
        $this->actingAs($admin)->from('/admin/usuarios/crear')->post('/admin/usuarios', [
            'name' => '', 'email' => $admin->email, 'rol_id' => 99999,
        ])->assertSessionHasErrors(['name', 'email', 'rol_id']);
    }
}
