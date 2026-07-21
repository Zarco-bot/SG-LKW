<?php

namespace Tests\Feature;

use App\Models\Auditoria;

/**
 * Flujo obligatorio de sucursal y sus reglas de seguridad.
 */
class SucursalFlujoTest extends Fase0TestCase
{
    public function test_sin_sucursal_activa_no_se_accede_a_home(): void
    {
        $u = $this->crearUsuario('superadmin');
        // be() autentica SIN fijar sucursal activa.
        $this->be($u);

        $this->get('/home')->assertRedirect(route('sucursal.seleccionar'));
    }

    public function test_selector_muestra_las_tres_para_usuario_nacional_sin_opcion_todas(): void
    {
        $u = $this->crearUsuario('superadmin');
        $this->be($u);

        $r = $this->get('/sucursal');
        $r->assertOk()
            ->assertSee('En que sucursal trabajaras', false)
            ->assertSee('LKW La Paz')->assertSee('LKW Cochabamba')->assertSee('LKW Santa Cruz');
        // No existe la opcion "Todas las sucursales".
        $r->assertDontSee('Todas las sucursales');
    }

    public function test_usuario_nacional_puede_elegir_cualquiera(): void
    {
        $u = $this->crearUsuario('gerente_general', 'LPZ');
        $this->be($u);

        foreach (['LPZ', 'CBB', 'SCZ'] as $cod) {
            $this->be($u);
            $this->post('/sucursal', ['sucursal_id' => $this->sucursal($cod)->id])
                ->assertRedirect(route('home'));
            $this->assertSame($this->sucursal($cod)->id, session('sucursal_activa_id'));
        }
    }

    public function test_usuario_local_solo_su_sucursal_y_otra_da_403(): void
    {
        $u = $this->crearUsuario('tecnico', 'CBB');   // local, alcance sucursal
        $this->be($u);

        // Su sucursal: permitido.
        $this->post('/sucursal', ['sucursal_id' => $this->sucursal('CBB')->id])->assertRedirect();
        $this->assertSame($this->sucursal('CBB')->id, session('sucursal_activa_id'));

        // Otra sucursal enviada manualmente: 403 auditado.
        $this->be($u);
        $this->post('/sucursal', ['sucursal_id' => $this->sucursal('LPZ')->id])->assertForbidden();
        $this->assertDatabaseHas('auditoria', ['user_id' => $u->id, 'accion' => Auditoria::ACCESO_DENEGADO, 'resultado' => 'denegado']);
    }

    public function test_seleccion_persiste_durante_la_sesion(): void
    {
        $u = $this->crearUsuario('jefe_administrativo', 'LPZ');
        $this->be($u);
        $this->post('/sucursal', ['sucursal_id' => $this->sucursal('SCZ')->id]);

        // Siguiente peticion: sigue activa sin volver a elegir.
        $this->get('/home')->assertOk();
        $this->assertSame($this->sucursal('SCZ')->id, session('sucursal_activa_id'));
    }

    public function test_cambiar_de_sucursal_cambia_lo_visible(): void
    {
        // Un usuario de La Paz y otro de Santa Cruz.
        $adminNacional = $this->crearUsuario('superadmin', 'LPZ');
        $localLpz = $this->crearUsuario('consulta', 'LPZ', ['name' => 'Persona LaPaz']);
        $localScz = $this->crearUsuario('consulta', 'SCZ', ['name' => 'Persona SantaCruz']);

        // Trabajando en La Paz ve al de La Paz, no al de Santa Cruz.
        $this->actingAs($adminNacional)->withSession(['sucursal_activa_id' => $this->sucursal('LPZ')->id])
            ->get('/admin/usuarios')->assertOk()->assertSee('Persona LaPaz')->assertDontSee('Persona SantaCruz');

        // Cambia a Santa Cruz: ahora ve al de Santa Cruz, no al de La Paz.
        $this->actingAs($adminNacional)->withSession(['sucursal_activa_id' => $this->sucursal('SCZ')->id])
            ->get('/admin/usuarios')->assertOk()->assertSee('Persona SantaCruz')->assertDontSee('Persona LaPaz');
    }

    public function test_sucursal_desactivada_en_sesion_se_descarta(): void
    {
        $u = $this->crearUsuario('superadmin', 'LPZ');
        $this->actingAs($u)->withSession(['sucursal_activa_id' => $this->sucursal('CBB')->id]);
        $this->sucursal('CBB')->update(['activo' => false]);

        $this->get('/home')->assertRedirect(route('sucursal.seleccionar'));
    }
}
