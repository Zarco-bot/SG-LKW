<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Permiso;
use App\Models\Rol;

class JerarquiaAdministrativaTest extends Fase0TestCase
{
    public function test_administrador_no_puede_resetear_desactivar_o_editar_cuentas_superiores(): void
    {
        $actor = $this->crearUsuario('jefe_administrativo');
        foreach (['superadmin', 'gerente_general'] as $slug) {
            $superior = $this->crearUsuario($slug);
            $hash = $superior->password;
            $this->actingAs($actor)->post("/admin/usuarios/{$superior->id}/reset")->assertForbidden();
            $this->post("/admin/usuarios/{$superior->id}/estado")->assertForbidden();
            $this->get("/admin/usuarios/{$superior->id}/editar")->assertForbidden();
            $this->put("/admin/usuarios/{$superior->id}", [
                'name' => 'Cambio', 'email' => $superior->email, 'rol_id' => $this->rol('consulta')->id,
            ])->assertForbidden();
            $this->assertSame($hash, $superior->fresh()->password);
            $this->assertTrue($superior->fresh()->activo);
            $this->assertSame($slug, $superior->fresh()->rol->slug);
        }
        $this->assertDatabaseHas('auditoria', [
            'user_id' => $actor->id, 'accion' => Auditoria::ACCESO_DENEGADO,
        ]);
    }

    public function test_administrador_puede_gestionar_cuenta_subordinada(): void
    {
        $actor = $this->crearUsuario('jefe_administrativo');
        $subordinado = $this->crearUsuario('consulta');
        $this->actingAs($actor)->post("/admin/usuarios/{$subordinado->id}/reset")
            ->assertRedirect()->assertSessionHas('password_temporal');
        $this->post("/admin/usuarios/{$subordinado->id}/estado")->assertRedirect();
        $this->assertFalse($subordinado->fresh()->activo);
    }

    public function test_editor_no_puede_quitar_permisos_o_desactivar_rol_superior(): void
    {
        $rol = Rol::create(['slug' => 'editor_basico', 'nombre' => 'Editor basico', 'alcance' => 'sucursal', 'activo' => true]);
        $rol->permisos()->sync(Permiso::whereIn('slug', ['panel.ver', 'roles.editar'])->pluck('id'));
        $actor = $this->crearUsuario('editor_basico');
        $superior = $this->rol('gerente_general');
        $previos = $superior->permisos->pluck('id')->sort()->values()->all();
        $this->actingAs($actor)->put("/admin/roles/{$superior->id}", [
            'nombre' => $superior->nombre, 'alcance' => 'sucursal', 'activo' => false, 'permisos' => [],
        ])->assertSessionHas('error');
        $this->assertTrue($superior->fresh()->activo);
        $this->assertSame($previos, $superior->fresh()->permisos->pluck('id')->sort()->values()->all());
    }
}
