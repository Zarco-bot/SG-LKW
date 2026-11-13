<?php

namespace Tests\Feature;

use App\Models\OrdenServicio;
use App\Models\Proforma;

/**
 * Cronograma vigente, actividad 2.1: "Contacto inicial y apertura de OS:
 * registro del inicio de la atención, apertura de la Orden de Servicio y
 * creación de la primera proforma vinculada". El trabajo de mantenimiento
 * sigue exigiendo aceptación; abrir el expediente no autoriza el trabajo.
 */
class ContactoInicialCronogramaTest extends Fase0TestCase
{
    public function test_primera_proforma_abre_expediente_sin_autorizar_mantenimiento(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');
        $this->actingAs($jefe)->post(route('proformas.store'), $this->datos())
            ->assertRedirect();
        $proforma = Proforma::firstOrFail();
        $orden = OrdenServicio::firstOrFail();
        $this->assertSame($orden->id, $proforma->orden_servicio_id);
        $this->assertSame($proforma->id, $orden->proforma_inicial_id);
        $this->assertSame(1, $orden->etapa);
        $this->assertSame(OrdenServicio::ABIERTA, $orden->estado);
        $this->assertNull($orden->fecha_recepcion);
        $this->actingAs($jefe)->post(route('ordenes-servicio.iniciar-mantenimiento', $orden))
            ->assertSessionHasErrors('proforma_inicial');
        $this->assertSame(OrdenServicio::ABIERTA, $orden->fresh()->estado);

        $this->actingAs($jefe)->post(route('proformas.aceptar', $proforma))->assertRedirect();
        $this->actingAs($jefe)->post(route('ordenes-servicio.iniciar-mantenimiento', $orden))->assertRedirect();
        $this->assertSame(OrdenServicio::EN_MANTENIMIENTO, $orden->fresh()->estado);
        $this->assertSame(2, $orden->fresh()->etapa);
        $this->assertNotNull($orden->fresh()->fecha_recepcion);
    }

    public function test_ruta_nueva_atencion_conserva_formulario_y_crea_una_sola_os(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');
        $this->actingAs($jefe)->get(route('ordenes-servicio.create'))->assertOk();
        $this->actingAs($jefe)->post(route('ordenes-servicio.store'), $this->datos())->assertRedirect();
        $proforma = Proforma::firstOrFail();
        $this->actingAs($jefe)->post(route('proformas.aceptar', $proforma));
        $this->actingAs($jefe)->post(route('ordenes-servicio.desde-proforma', $proforma));
        $this->assertDatabaseCount('ordenes_servicio', 1);
    }

    public function test_se_pueden_completar_datos_de_contacto_sin_inventar_recepcion(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');
        $this->actingAs($jefe)->post(route('proformas.store'), $this->datos());
        $orden = OrdenServicio::firstOrFail();
        $this->actingAs($jefe)->put(route('ordenes-servicio.update', $orden), [
            'lock_version' => $orden->lock_version,
            'cliente_nombre' => $orden->cliente_nombre,
            'vehiculo_placa' => $orden->vehiculo_placa,
            'cantidad_llaves' => 0,
            'fecha_recepcion' => null,
            'fecha_estimada_entrega' => today()->addDays(5)->format('Y-m-d'),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNull($orden->fresh()->fecha_recepcion);
        $this->assertSame(1, $orden->fresh()->etapa);
    }

    public function test_corregir_primera_proforma_actualiza_identidad_de_os_sin_duplicarla(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');
        $datos = $this->datos();
        $this->actingAs($jefe)->post(route('proformas.store'), $datos);
        $proforma = Proforma::firstOrFail();
        $orden = OrdenServicio::firstOrFail();
        $datos['cliente_nombre'] = 'Cliente con nombre corregido';
        $datos['implemento_descripcion'] = 'Remolque corregido';
        $this->actingAs($jefe)->put(route('proformas.update', $proforma), $datos)
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Cliente con nombre corregido', $orden->fresh()->cliente_nombre);
        $this->assertSame('Remolque corregido', $orden->fresh()->implemento_descripcion);
        $this->assertDatabaseCount('ordenes_servicio', 1);
    }

    public function test_rechazo_inicial_no_borra_os_ni_autoriza_taller_a_anularla(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');
        $this->actingAs($jefe)->post(route('proformas.store'), $this->datos());
        $proforma = Proforma::firstOrFail();
        $orden = OrdenServicio::firstOrFail();
        $this->actingAs($jefe)->post(route('proformas.rechazar', $proforma), [
            'motivo' => 'El cliente no desea realizar el servicio.',
        ])->assertRedirect();
        $this->assertSame(Proforma::RECHAZADA, $proforma->fresh()->estado);
        $this->assertSame(OrdenServicio::ABIERTA, $orden->fresh()->estado);
        $this->actingAs($jefe)->post(route('ordenes-servicio.anular', $orden), [
            'motivo' => 'Rechazo del servicio por parte del cliente.',
        ])->assertForbidden();
        $gerente = $this->crearUsuario('gerente_servicios');
        $this->actingAs($gerente)->post(route('ordenes-servicio.anular', $orden), [
            'motivo' => 'Rechazo del servicio por parte del cliente.',
        ])->assertRedirect();
        $this->assertSame(OrdenServicio::ANULADA, $orden->fresh()->estado);
        $this->assertDatabaseCount('ordenes_servicio', 1);
    }

    private function datos(): array
    {
        return [
            'fecha' => today()->format('Y-m-d'), 'validez_dias' => 10,
            'cliente_nombre' => 'Cliente de cronograma', 'cliente_nit' => 'PRUEBA-INICIO',
            'vehiculo_marca_serie' => 'Volvo', 'vehiculo_modelo' => 'FH',
            'vehiculo_placa' => 'CRONO-01', 'vehiculo_chasis' => 'CHASIS-CRONO-01',
            'implemento_descripcion' => 'Remolque', 'implemento_modelo' => 'Modelo A',
            'forma_pago' => 'Contra entrega',
            'accion' => 'enviar', 'items' => [
                ['tipo' => 'mano_obra', 'descripcion' => 'Diagnóstico inicial', 'ut' => 1],
            ],
        ];
    }
}
