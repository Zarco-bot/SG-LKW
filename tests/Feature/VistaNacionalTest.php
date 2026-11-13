<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\OrdenServicio;
use App\Models\Proforma;
use Database\Seeders\OrdenServicioPruebaSeeder;

class VistaNacionalTest extends Fase0TestCase
{
    public function test_nacional_se_elige_explicitamente_y_consolida_lecturas(): void
    {
        $this->seed(OrdenServicioPruebaSeeder::class);
        $gerente = $this->crearUsuario('gerente_general', 'LPZ');
        $orden = OrdenServicio::where('es_prueba', true)->firstOrFail();
        $proforma = Proforma::where('orden_servicio_id', $orden->id)->firstOrFail();

        $this->actingAs($gerente)->get(route('ordenes-servicio.index'))
            ->assertDontSee($orden->numero);
        $this->post('/sucursal', ['contexto' => 'nacional'])->assertRedirect(route('home'));
        $this->assertTrue(session('vista_nacional'));
        $this->assertNull(session('sucursal_activa_id'));
        $this->get('/home')->assertOk()->assertSee('Vista nacional de solo consulta');
        $this->get(route('ordenes-servicio.index'))->assertOk()->assertSee($orden->numero);
        $this->get(route('ordenes-servicio.show', $orden))->assertOk();
        $this->get(route('proformas.index'))->assertOk()->assertSee($proforma->numero);
        $this->get(route('proformas.show', $proforma))->assertOk();
    }

    public function test_nacional_bloquea_escrituras_y_formularios_de_edicion(): void
    {
        $gerente = $this->crearUsuario('gerente_general');
        $this->actingAs($gerente)->post('/sucursal', ['contexto' => 'nacional']);
        $this->post('/proformas', [])->assertForbidden();
        $this->get(route('proformas.create'))->assertForbidden();
        $this->post('/admin/usuarios', [])->assertForbidden();
        $this->assertDatabaseHas('auditoria', [
            'user_id' => $gerente->id, 'accion' => Auditoria::ACCESO_DENEGADO,
            'resultado' => 'denegado',
        ]);
        $this->post('/sucursal', ['sucursal_id' => $this->sucursal('SCZ')->id])->assertRedirect();
        $this->assertNull(session('vista_nacional'));
        $this->assertSame($this->sucursal('SCZ')->id, session('sucursal_activa_id'));
    }

    public function test_local_no_puede_falsificar_contexto_nacional(): void
    {
        $local = $this->crearUsuario('jefe_taller', 'CBB');
        $this->actingAs($local)->get('/sucursal')->assertDontSee('Entrar a vista nacional');
        $this->post('/sucursal', ['contexto' => 'nacional'])->assertForbidden();
        $this->withSession(['vista_nacional' => true])->get('/home')
            ->assertRedirect(route('sucursal.seleccionar'));
    }

    public function test_retiro_de_alcance_nacional_invalida_contexto_y_logout_lo_limpia(): void
    {
        $gerente = $this->crearUsuario('gerente_general');
        $this->actingAs($gerente)->post('/sucursal', ['contexto' => 'nacional']);
        $gerente->update(['alcance' => 'sucursal']);
        $this->be($gerente->fresh());
        $this->get('/home')->assertRedirect(route('sucursal.seleccionar'));
        $this->assertNull(session('vista_nacional'));
        $this->withSession(['vista_nacional' => true])->post('/logout')->assertRedirect(route('login'));
        $this->assertNull(session('vista_nacional'));
    }
}
