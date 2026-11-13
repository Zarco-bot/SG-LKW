<?php

namespace Tests\Feature;

use App\Models\OrdenServicio;
use App\Models\Permiso;
use App\Models\Proforma;
use App\Models\Rol;

class IntegridadProformaInicialTest extends Fase0TestCase
{
    public function test_guardar_no_puede_inyectar_aceptacion_ni_rechazo_de_items(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');
        $datos = $this->datos();
        $datos['items'][0]['decision_cliente'] = 'rechazado';
        $this->actingAs($jefe)->post(route('proformas.store'), $datos)->assertSessionHasNoErrors();
        $proforma = Proforma::firstOrFail();
        $this->assertSame('pendiente', $proforma->items()->firstOrFail()->decision_cliente);
        $this->actingAs($jefe)->post(route('proformas.aceptar', $proforma))->assertSessionHasNoErrors();
        $this->assertSame('aceptado', $proforma->items()->firstOrFail()->decision_cliente);
        $this->assertSame('413.00', $proforma->fresh()->total);
    }

    public function test_os_anulada_impide_editar_y_guardar_su_proforma_inicial(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');
        $this->actingAs($jefe)->post(route('proformas.store'), $this->datos());
        $proforma = Proforma::firstOrFail();
        $proforma->ordenServicio->update(['estado' => OrdenServicio::ANULADA]);
        $this->actingAs($jefe)->get(route('proformas.edit', $proforma))->assertStatus(409);
        $this->actingAs($jefe)->put(route('proformas.update', $proforma), $this->datos())->assertStatus(409);
        $this->assertSame('Cliente de integridad', $proforma->fresh()->cliente_nombre);
    }

    public function test_permiso_solo_proforma_no_permite_abrir_os_implicitamente(): void
    {
        $rol = Rol::create(['slug' => 'solo_proforma', 'nombre' => 'Solo proforma', 'alcance' => 'sucursal', 'activo' => true]);
        $rol->permisos()->attach(Permiso::where('slug', 'proformas.crear')->value('id'));
        $usuario = $this->crearUsuario('solo_proforma');
        $this->actingAs($usuario)->post(route('proformas.store'), $this->datos())->assertForbidden();
        $this->assertDatabaseCount('ordenes_servicio', 0);
        $this->assertDatabaseCount('proformas', 0);
        $this->assertDatabaseCount('clientes', 0);
    }

    private function datos(): array
    {
        return [
            'fecha' => today()->format('Y-m-d'), 'validez_dias' => 10,
            'cliente_nombre' => 'Cliente de integridad', 'vehiculo_placa' => 'INT-01',
            'forma_pago' => 'Contra entrega', 'accion' => 'enviar',
            'items' => [['tipo' => 'mano_obra', 'descripcion' => 'Revisión', 'ut' => 1]],
        ];
    }
}
