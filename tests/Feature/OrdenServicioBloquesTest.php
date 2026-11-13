<?php

namespace Tests\Feature;

use App\Models\OrdenServicio;
use App\Models\Proforma;
use App\Models\User;

/**
 * Bloques operativos del formulario impreso de la Orden de Servicio.
 *
 * Mantenimiento preventivo, correctivo, lubricación, lavado, inventario
 * ampliado y servicios recomendados. Todo relacional y compatible con las
 * órdenes que ya existían.
 */
class OrdenServicioBloquesTest extends Fase0TestCase
{
    public function test_una_orden_nueva_ofrece_el_inventario_completo(): void
    {
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $html = $this->actingAs($jefe)->get(route('ordenes-servicio.edit', $orden))->assertOk();

        // Del catálogo original y del detalle del papel.
        $html->assertSee('Gata');
        $html->assertSee('Guiñador izquierdo');
        $html->assertSee('Vidrio deflector lateral derecho');
        $html->assertSee('Tapa de tanque de combustible');

        $catalogo = config('orden_servicio.inventario_recepcion');
        $this->assertGreaterThanOrEqual(
            40,
            count($catalogo),
            'El inventario del formulario impreso ronda los 40 ítems.'
        );
        // Las claves de la versión 1 no se renombraron.
        foreach (['radio', 'gata', 'llave_ruedas', 'triangulo', 'extintor', 'llanta_auxilio'] as $clave) {
            $this->assertArrayHasKey($clave, $catalogo);
        }
    }

    public function test_una_orden_anterior_sigue_mostrando_su_inventario(): void
    {
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        // Se simula una OS de antes: sin filas relacionales y con el JSON
        // antiguo, que incluye claves generales ya desglosadas en el papel.
        $orden->checklist()->delete();
        $orden->update(['inventario_recepcion' => [
            'gata' => true,
            'radio' => false,
            'luces' => true,      // clave general de la versión 1
            'espejos' => true,
        ]]);

        $filas = collect($orden->fresh()->inventarioParaMostrar())->keyBy('clave');

        $this->assertTrue($filas['gata']['presente']);
        $this->assertFalse($filas['radio']['presente']);
        $this->assertTrue($filas['luces']['presente'], 'La clave antigua debe seguir leyéndose.');
        $this->assertTrue($filas['luces']['heredado'], 'Y quedar marcada como heredada.');
        $this->assertSame('Luces completas', $filas['luces']['etiqueta']);

        $this->actingAs($jefe)->get(route('ordenes-servicio.show', $orden))
            ->assertOk()
            ->assertSee('Luces completas');
    }

    public function test_la_hoja_muestra_los_cuatro_bloques_del_papel(): void
    {
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $html = $this->actingAs($jefe)->get(route('ordenes-servicio.edit', $orden))->assertOk();

        $html->assertSee('Servicio de mantenimiento preventivo');
        $html->assertSee('Servicio de mantenimiento correctivo a realizar');
        $html->assertSee('Servicio de lubricación');
        $html->assertSee('Lavado');
        $html->assertSee('Servicios recomendados por el taller');
        // Y sus casillas concretas.
        $html->assertSee('Asentamiento');
        $html->assertSee('Garantía externa');
        $html->assertSee('Corona');
        $html->assertSee('name="checklist[preventivo][mp2]"', false);
        $html->assertSee('name="checklist[lubricacion][motor]"', false);
        $html->assertSee('name="trabajos_correctivos[0]"', false);
        $html->assertSee('name="servicios_recomendados[0][kilometraje]"', false);
        // Ya no queda ningún recuadro sin habilitar.
        $html->assertDontSee('Pendiente de habilitar');
    }

    public function test_los_bloques_se_guardan_de_forma_relacional(): void
    {
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'checklist' => [
                    'inventario' => ['gata' => 'si', 'triangulo' => 'si'],
                    'preventivo' => ['mp1' => 'si', 'garantia_interna' => 'si'],
                    'lubricacion' => ['motor' => 'cambio', 'caja' => 'revision'],
                    'lavado_mantenimiento' => ['ruedas' => 'si'],
                    'lavado_entrega' => ['camion' => 'si'],
                ],
                'trabajos_correctivos' => ['Cambio de retén trasero', '', 'Ajuste de frenos'],
                'servicios_recomendados' => [
                    ['descripcion' => 'Revisar juego de dirección', 'kilometraje' => 500000, 'horas' => null],
                    ['descripcion' => '', 'kilometraje' => 1000, 'horas' => 5],
                ],
            ]))
            ->assertRedirect();

        $orden->refresh()->load(['checklist', 'trabajosCorrectivos', 'serviciosRecomendados']);

        $this->assertSame('cambio', $orden->respuestasDe('lubricacion')->get('motor')->valor);
        $this->assertSame('revision', $orden->respuestasDe('lubricacion')->get('caja')->valor);
        $this->assertSame('si', $orden->respuestasDe('preventivo')->get('mp1')->valor);
        $this->assertNull($orden->respuestasDe('preventivo')->get('mp3'), 'Lo no marcado no se guarda.');
        $this->assertTrue($orden->respuestasDe('inventario')->get('gata')->marcado());

        // La etiqueta vigente queda congelada junto a la respuesta.
        $this->assertSame('Gata', $orden->respuestasDe('inventario')->get('gata')->item_etiqueta);
        $this->assertSame(
            (int) config('orden_servicio.catalogo_version'),
            (int) $orden->respuestasDe('inventario')->get('gata')->catalogo_version
        );

        // Las líneas vacías se descartan y el orden se renumera.
        $this->assertCount(2, $orden->trabajosCorrectivos);
        $this->assertSame('Cambio de retén trasero', $orden->trabajosCorrectivos->first()->descripcion);
        $this->assertSame(2, (int) $orden->trabajosCorrectivos->last()->orden);

        $this->assertCount(1, $orden->serviciosRecomendados);
        $this->assertSame(500000, (int) $orden->serviciosRecomendados->first()->kilometraje);
    }

    public function test_el_servidor_ignora_valores_que_no_estan_en_el_catalogo(): void
    {
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
                'checklist' => [
                    // Clave inventada y valor inválido para esa categoría.
                    'preventivo' => ['no_existe' => 'si', 'mp1' => 'revision'],
                    'lubricacion' => ['motor' => 'si'],
                ],
            ]))
            ->assertRedirect();

        $orden->refresh()->load('checklist');
        $this->assertCount(
            0,
            $orden->checklist->where('categoria', 'preventivo'),
            'Ni la clave inventada ni el valor fuera de catálogo se guardan.'
        );
        $this->assertCount(
            0,
            $orden->checklist->where('categoria', 'lubricacion'),
            'La lubricación solo admite revisión o cambio.'
        );
    }

    public function test_guardar_de_nuevo_reemplaza_las_respuestas_anteriores(): void
    {
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
            'checklist' => ['preventivo' => ['mp1' => 'si', 'mp2' => 'si']],
        ]));
        $orden->refresh();

        $this->actingAs($jefe)->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
            'checklist' => ['preventivo' => ['mp3' => 'si']],
        ]));

        $orden->refresh()->load('checklist');
        $preventivo = $orden->respuestasDe('preventivo');
        $this->assertCount(1, $preventivo);
        $this->assertNotNull($preventivo->get('mp3'));
        $this->assertNull($preventivo->get('mp1'), 'El formulario se reescribe, no se acumula.');
    }

    public function test_los_bloques_entran_en_la_copia_inalterable_del_cierre(): void
    {
        [$jefe, $orden] = $this->ordenEnMantenimiento();

        $this->actingAs($jefe)->put(route('ordenes-servicio.update', $orden), $this->payloadEdicion($orden, [
            'diagnostico_actual' => 'Trabajo terminado y verificado.',
            'antecedentes_servicio' => 'Solicitud de mantenimiento del cliente.',
            'acciones_realizadas' => 'Se completaron las tareas autorizadas.',
            'conclusiones_servicio' => 'Vehículo verificado.',
            'recomendaciones' => 'Control periódico.',
            'repuestos_utilizados' => 'Retén y repuestos autorizados.',
            'jefe_taller_responsable' => 'Mauricio Rojas',
            // 150 cubre el costo conocido de los repuestos (60 x 2 = 120) y deja
            // el ratio en 300 / 150 = 2,00, justo el mínimo exigido.
            'costo_total_interno' => 150,
            'checklist' => [
                'preventivo' => ['mp1' => 'si'],
                'lubricacion' => ['motor' => 'cambio'],
            ],
            'trabajos_correctivos' => ['Cambio de retén trasero'],
            'servicios_recomendados' => [
                ['descripcion' => 'Revisar dirección', 'kilometraje' => 500000],
            ],
        ]))->assertRedirect();

        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.preparar-cierre', $orden->fresh()))
            ->assertRedirect();
        $orden->refresh();
        $this->assertSame(
            OrdenServicio::LISTA_CIERRE,
            $orden->estado,
            'Con diagnóstico, jefe de taller y costo suficiente la OS debe quedar lista para cerrar.'
        );

        $this->actingAs($jefe)->post(route('ordenes-servicio.cerrar', $orden))->assertRedirect();

        $cierre = $orden->fresh()->cierres()->firstOrFail();
        $servicio = $cierre->documento_snapshot['servicio'];

        $this->assertArrayHasKey('bloques', $servicio);
        $this->assertSame('Cambio de retén trasero', $servicio['trabajos_correctivos'][0]['descripcion']);
        $this->assertSame(500000, $servicio['servicios_recomendados'][0]['kilometraje']);
        $this->assertSame('cambio', $servicio['bloques']['lubricacion']['items'][0]['valor']);
    }

    public function test_los_permisos_siguen_mandando(): void
    {
        [, $orden] = $this->ordenEnMantenimiento();

        $consulta = $this->crearUsuario('consulta');
        $this->actingAs($consulta)->get(route('ordenes-servicio.edit', $orden))->assertForbidden();
    }

    // ==================== apoyo ====================

    /**
     * Payload completo de edición, con los campos obligatorios ya puestos.
     */
    protected function payloadEdicion(OrdenServicio $orden, array $cambios = []): array
    {
        return array_replace([
            'lock_version' => $orden->fresh()->lock_version,
            'fecha_recepcion' => $orden->fecha_recepcion->format('Y-m-d'),
            'cliente_nombre' => $orden->cliente_nombre,
            'cantidad_llaves' => 2,
            'vehiculo_placa' => $orden->vehiculo_placa,
        ], $cambios);
    }

    /**
     * @return array{0: User, 1: OrdenServicio}
     */
    protected function ordenEnMantenimiento(): array
    {
        $jefe = $this->crearUsuario('jefe_taller', 'LPZ');

        $this->actingAs($jefe)->post(route('proformas.store'), [
            'fecha' => now()->format('Y-m-d'),
            'validez_dias' => 10,
            'cliente_nombre' => 'Luis Cárcamo',
            'cliente_nit' => '1023181028',
            'vehiculo_marca_serie' => 'Constellation',
            'vehiculo_placa' => '5707-GCN',
            'forma_pago' => 'Contra entrega de la unidad',
            'descuento' => 0,
            'accion' => 'enviar',
            'items' => [
                'repuesto_0' => [
                    'tipo' => 'repuesto',
                    'descripcion' => 'Soporte',
                    'cantidad' => 2,
                    'unidad' => 'pz',
                    'precio_unitario' => 150,
                    'costo_compra_unitario' => 60,
                    'proveedor_elegido' => 'Covimor',
                ],
            ],
        ]);

        $proforma = Proforma::firstOrFail();
        $this->actingAs($jefe)->post(route('proformas.aceptar', $proforma), ['referencia' => 'Firmada']);
        $this->actingAs($jefe)->post(route('ordenes-servicio.desde-proforma', $proforma));

        $orden = OrdenServicio::firstOrFail();
        $this->actingAs($jefe)->post(route('ordenes-servicio.iniciar-mantenimiento', $orden));

        return [$jefe, $orden->fresh()];
    }
}
