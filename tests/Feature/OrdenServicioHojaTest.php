<?php

namespace Tests\Feature;

use App\Models\OrdenServicio;
use App\Models\Proforma;
use App\Models\User;

/**
 * La Orden de Servicio como documento de dos caras.
 *
 * Comprueba la presentación nueva sin tocar el contrato con el controlador:
 * los mismos nombres de campo, las mismas rutas y los mismos permisos.
 */
class OrdenServicioHojaTest extends Fase0TestCase
{
    /** Campos obligatorios de la edición: si faltan en la hoja, no se puede guardar. */
    private const OBLIGATORIOS = [
        'lock_version', 'fecha_recepcion', 'cliente_nombre', 'cantidad_llaves',
    ];

    public function test_la_orden_se_muestra_como_hoja_de_dos_caras(): void
    {
        [$jefe, $orden] = $this->ordenConProformaAceptada();

        $html = $this->actingAs($jefe)->get(route('ordenes-servicio.show', $orden))->assertOk();

        $html->assertSee('doc-modo', false);
        $html->assertSee('os-hoja', false);
        $html->assertSee('ORDEN DE SERVICIO');
        // Las dos caras existen y el conmutador 1 / 2 también.
        $html->assertSee('data-cara="1"', false);
        $html->assertSee('data-cara="2"', false);
        $html->assertSee('data-ir-cara="1"', false);
        $html->assertSee('data-ir-cara="2"', false);
        $html->assertSee('HOJA DE COSTOS POR SERVICIO');
    }

    public function test_el_anverso_trae_los_datos_del_documento_de_lkw(): void
    {
        [$jefe, $orden] = $this->ordenConProformaAceptada();

        $html = $this->actingAs($jefe)->get(route('ordenes-servicio.show', $orden))->assertOk();

        $html->assertSee('Datos del cliente');
        $html->assertSee('Características del vehículo');
        $html->assertSee('Características del implemento');
        $html->assertSee('Inventario de equipo');
        $html->assertSee($orden->numero);
        $html->assertSee($orden->cliente_nombre);
        // Los cuatro bloques del papel, ya implementados.
        $html->assertSee('Servicio de mantenimiento preventivo');
        $html->assertSee('Servicio de mantenimiento correctivo a realizar');
        $html->assertSee('Servicio de lubricación');
        $html->assertSee('Servicios recomendados por el taller');
        $html->assertDontSee('Pendiente de habilitar');
    }

    public function test_el_reverso_se_calcula_desde_la_proforma_aceptada(): void
    {
        [$jefe, $orden] = $this->ordenConProformaAceptada();
        $aceptada = $orden->proformas()->where('estado', Proforma::ACEPTADA)->firstOrFail();

        $html = $this->actingAs($jefe)->get(route('ordenes-servicio.show', $orden))->assertOk();

        // Una sola fuente de verdad: el reverso nombra la proforma de la que sale.
        $html->assertSee($aceptada->numero);
        $html->assertSee('MO · Servicios de mantenimiento');
        $html->assertSee('Repuestos (varios) / NK');
        $html->assertSee('Total aceptado del servicio');
    }

    public function test_la_proforma_vigente_marca_lo_aprobado(): void
    {
        [$jefe, $orden] = $this->ordenConProformaAceptada();

        $html = $this->actingAs($jefe)->get(route('ordenes-servicio.show', $orden))->assertOk();

        $html->assertSee('Proforma vigente');
        $html->assertSee('os-fila-aceptada', false);
        $html->assertSee('os-marca-aceptado', false);
        $html->assertSee('Aprobado');
    }

    public function test_la_edicion_usa_la_misma_hoja_con_los_campos_abiertos(): void
    {
        [$jefe, $orden] = $this->ordenConProformaAceptada();
        $orden->update(['estado' => OrdenServicio::EN_MANTENIMIENTO, 'fecha_recepcion' => now()->toDateString()]);

        $html = $this->actingAs($jefe)->get(route('ordenes-servicio.edit', $orden))->assertOk();

        $html->assertSee('os-hoja', false);
        $html->assertSee('ORDEN DE SERVICIO');
        // Sin los campos obligatorios el formulario no podría guardarse.
        foreach (self::OBLIGATORIOS as $campo) {
            $html->assertSee('name="'.$campo.'"', false);
        }
        // Los datos firmados se ven bloqueados pero siguen viajando en el envío:
        // readonly sí, disabled no.
        $html->assertSee('readonly name="cliente_nombre"', false);
        $html->assertDontSee('disabled name="cliente_nombre"', false);
        $html->assertSee('name="inventario_recepcion[', false);
    }

    public function test_la_hoja_editable_sigue_guardando_contra_el_backend(): void
    {
        [$jefe, $orden] = $this->ordenConProformaAceptada();
        $orden->update(['estado' => OrdenServicio::EN_MANTENIMIENTO, 'fecha_recepcion' => now()->toDateString()]);

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), [
                'lock_version' => $orden->lock_version,
                'fecha_recepcion' => $orden->fecha_recepcion->format('Y-m-d'),
                'cliente_nombre' => $orden->cliente_nombre,
                'cantidad_llaves' => 3,
                'vehiculo_placa' => $orden->vehiculo_placa,
                'diagnostico_actual' => 'Revisión completa del eje trasero.',
                'jefe_taller_responsable' => 'Mauricio Rojas',
                'nivel_combustible' => 50,
                'inventario_recepcion' => ['gata' => 1],
            ])
            ->assertRedirect(route('ordenes-servicio.show', $orden));

        $orden->refresh();
        $this->assertSame(3, (int) $orden->cantidad_llaves);
        $this->assertSame('Mauricio Rojas', $orden->jefe_taller_responsable);
        $this->assertTrue((bool) data_get($orden->inventario_recepcion, 'gata'));
    }

    public function test_la_hoja_se_rellena_desde_la_propia_orden(): void
    {
        [$jefe, $orden] = $this->ordenConProformaAceptada();
        $orden->update(['estado' => OrdenServicio::EN_MANTENIMIENTO, 'fecha_recepcion' => now()->toDateString()]);

        // Sin pasar por otra pantalla: la hoja de la OS ya trae los campos.
        $html = $this->actingAs($jefe)->get(route('ordenes-servicio.show', $orden))->assertOk();
        $html->assertSee('id="ordenServicioForm"', false);
        $html->assertSee('name="lock_version"', false);
        $html->assertSee('name="cantidad_llaves"', false);
        $html->assertSee('Guardar Orden de Servicio');

        // Y guarda contra la misma ruta de siempre.
        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), [
                'lock_version' => $orden->fresh()->lock_version,
                'fecha_recepcion' => $orden->fecha_recepcion->format('Y-m-d'),
                'cliente_nombre' => $orden->cliente_nombre,
                'cantidad_llaves' => 4,
                'vehiculo_placa' => $orden->vehiculo_placa,
            ])
            ->assertRedirect(route('ordenes-servicio.show', $orden));

        $this->assertSame(4, (int) $orden->fresh()->cantidad_llaves);
    }

    public function test_una_orden_cerrada_no_se_puede_rellenar(): void
    {
        [$jefe, $orden] = $this->ordenConProformaAceptada();
        $orden->update(['estado' => OrdenServicio::LISTA_CIERRE]);

        $this->actingAs($jefe)->get(route('ordenes-servicio.show', $orden))
            ->assertOk()
            ->assertDontSee('id="ordenServicioForm"', false)
            ->assertDontSee('Guardar Orden de Servicio');
    }

    public function test_los_permisos_y_la_sucursal_siguen_mandando(): void
    {
        [, $orden] = $this->ordenConProformaAceptada();

        $consulta = $this->crearUsuario('consulta');
        $this->actingAs($consulta)->get(route('ordenes-servicio.show', $orden))->assertForbidden();

        $otraSucursal = $this->crearUsuario('jefe_taller', 'SCZ');
        $this->actingAs($otraSucursal)->get(route('ordenes-servicio.show', $orden))->assertNotFound();
    }

    /**
     * Recorrido mínimo: proforma aceptada en la Parte 1 y OS abierta desde ella.
     *
     * @return array{0: User, 1: OrdenServicio}
     */
    protected function ordenConProformaAceptada(): array
    {
        $jefe = $this->crearUsuario('jefe_taller', 'LPZ');

        $this->actingAs($jefe)->post(route('proformas.store'), [
            'fecha' => now()->format('Y-m-d'),
            'validez_dias' => 10,
            'cliente_nombre' => 'Luis Cárcamo',
            'cliente_empresa' => 'R&M Rigmaster',
            'cliente_nit' => '1023181028',
            'vehiculo_marca_serie' => 'Constellation',
            'vehiculo_placa' => '5707-GCN',
            'vehiculo_chasis' => '9535J8279NR041835',
            'forma_pago' => 'Contra entrega de la unidad',
            'descuento' => 0,
            'accion' => 'enviar',
            'items' => [
                'mano_obra_0' => [
                    'tipo' => 'mano_obra',
                    'descripcion' => 'Cambio de parachoque',
                    'ut' => 1.5,
                ],
                'repuesto_0' => [
                    'tipo' => 'repuesto',
                    'descripcion' => 'Soporte',
                    'cantidad' => 2,
                    'unidad' => 'pz',
                    'precio_unitario' => 100,
                    'costo_compra_unitario' => 60,
                    'proveedor_elegido' => 'Covimor',
                ],
            ],
        ]);

        $proforma = Proforma::firstOrFail();
        $this->actingAs($jefe)->post(route('proformas.aceptar', $proforma), ['referencia' => 'Firmada']);
        $this->actingAs($jefe)->post(route('ordenes-servicio.desde-proforma', $proforma));

        return [$jefe, OrdenServicio::firstOrFail()];
    }
}
