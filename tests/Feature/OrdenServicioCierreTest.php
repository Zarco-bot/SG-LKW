<?php

namespace Tests\Feature;

use App\Models\OrdenServicio;
use App\Models\OrdenServicioAprobacionRatio;
use App\Models\OrdenServicioCierre;
use App\Models\Proforma;
use App\Models\User;

class OrdenServicioCierreTest extends Fase0TestCase
{
    public function test_informe_completo_y_ut_quedan_en_el_cierre_sin_exponer_costos(): void
    {
        [$jefe, , $orden] = $this->crearOrdenEnMantenimiento();
        $this->guardarCosto($jefe, $orden, 409.75);
        $orden->refresh();
        $orden->update(['conclusiones_servicio' => null]);
        $this->actingAs($jefe)->post(route('ordenes-servicio.preparar-cierre', $orden))
            ->assertSessionHasErrors('conclusiones_servicio');
        $orden->update(['conclusiones_servicio' => 'Servicio verificado satisfactoriamente.']);
        $orden->registrosUtDiarios()->create([
            'fecha' => today(), 'tecnico_nombre' => 'Técnico final', 'ut' => 1.25,
            'observacion' => 'Trabajo realizado', 'creado_por' => $jefe->id, 'actualizado_por' => $jefe->id,
        ]);
        $this->actingAs($jefe)->post(route('ordenes-servicio.preparar-cierre', $orden))->assertSessionHasNoErrors();
        $this->actingAs($jefe)->post(route('ordenes-servicio.cerrar', $orden))->assertSessionHasNoErrors();
        $cierre = $orden->fresh()->cierres()->firstOrFail();
        $this->assertSame('Servicio verificado satisfactoriamente.', data_get($cierre->documento_snapshot, 'servicio.conclusiones'));
        $this->assertSame('Dos filtros instalados.', data_get($cierre->documento_snapshot, 'servicio.repuestos_utilizados'));
        $this->assertEquals(1.25, data_get($cierre->documento_snapshot, 'servicio.registros_ut_diarios.0.ut'));
        $this->actingAs($jefe)->get(route('ordenes-servicio.documentos.show', [$orden, $cierre]))
            ->assertOk()->assertSee('Servicio verificado satisfactoriamente.')
            ->assertSee('Dos filtros instalados.')->assertDontSee('costo_total_interno');
    }

    public function test_edita_campos_definitivos_y_detecta_edicion_con_version_vencida(): void
    {
        [$jefe, , $orden] = $this->crearOrden();
        $versionInicial = $orden->lock_version;
        $clienteFirmado = $orden->cliente_nombre;
        $placaFirmada = $orden->vehiculo_placa;

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadOrden($orden, [
                'lock_version' => $versionInicial,
                'cliente_nombre' => 'Intento de cambiar identidad',
                'vehiculo_placa' => 'OTRA-PLACA',
                'forma_contacto_cliente' => 'whatsapp',
                'cliente_contacto' => 'Responsable de flota',
                'vehiculo_cilindrada_cc' => 12777,
                'vehiculo_numero_empresa' => 'INT-44',
                'implemento_color' => 'Rojo',
                'implemento_chasis' => 'IMP-CHASIS-44',
                'inventario_recepcion' => [
                    'radio' => 1,
                    'gata' => 1,
                ],
                'costo_total_interno' => 409.75,
            ]))
            ->assertRedirect(route('ordenes-servicio.show', $orden));

        $orden->refresh();
        $this->assertSame($versionInicial + 1, $orden->lock_version);
        $this->assertSame('whatsapp', $orden->forma_contacto_cliente);
        $this->assertSame('Responsable de flota', $orden->cliente_contacto);
        $this->assertSame($clienteFirmado, $orden->cliente_nombre);
        $this->assertSame($placaFirmada, $orden->vehiculo_placa);
        $this->assertSame(12777, $orden->vehiculo_cilindrada_cc);
        $this->assertTrue((bool) data_get($orden->inventario_recepcion, 'radio'));
        $this->assertFalse((bool) data_get($orden->inventario_recepcion, 'extintor'));
        $this->assertSame('2.0000', $orden->indicador_beneficio);

        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadOrden($orden, [
                'lock_version' => $versionInicial,
                'nombre' => 'Cambio que debe rechazarse',
            ]))
            ->assertSessionHasErrors('lock_version');
        $this->assertNotSame('Cambio que debe rechazarse', $orden->fresh()->nombre);

        $jefeOtraSucursal = $this->crearUsuario('jefe_taller', 'CBB');
        $this->actingAs($jefeOtraSucursal)
            ->get(route('ordenes-servicio.edit', $orden))
            ->assertNotFound();
    }

    public function test_ratio_igual_al_minimo_cierra_y_genera_snapshot_sin_datos_internos(): void
    {
        [$jefe, , $orden] = $this->crearOrdenEnMantenimiento();
        $this->guardarCosto($jefe, $orden, 409.75);

        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.preparar-cierre', $orden))
            ->assertRedirect();

        $orden->refresh();
        $this->assertSame(OrdenServicio::LISTA_CIERRE, $orden->estado);
        $this->assertSame('819.50', $orden->total_final);
        $this->assertSame('2.0000', $orden->indicador_beneficio);
        $this->assertSame('2.0000', $orden->umbral_beneficio_cierre);

        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.cerrar', $orden))
            ->assertRedirect();

        $orden->refresh();
        $cierre = OrdenServicioCierre::where('orden_servicio_id', $orden->id)
            ->firstOrFail();
        $json = json_encode(
            $cierre->documento_snapshot,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );

        $this->assertSame(OrdenServicio::CERRADA, $orden->estado);
        $this->assertSame(1, $cierre->version);
        $this->assertSame(hash('sha256', $json), $cierre->documento_hash);
        $this->assertNull($cierre->aprobacion_ratio_id);
        $this->assertArrayNotHasKey('costo_total_interno', $cierre->documento_snapshot);
        $this->assertArrayNotHasKey('indicador_beneficio', $cierre->documento_snapshot);

        $this->actingAs($jefe)
            ->get(route('ordenes-servicio.documentos.show', [$orden, $cierre]))
            ->assertOk()
            ->assertSee('LISTA PARA FACTURACIÓN')
            ->assertSee($orden->numero)
            ->assertSee('ORDEN-CLIENTE-2026')
            ->assertSee('jefe.taller@cliente.test')
            ->assertSee('12777 cc')
            ->assertSee('INT-44')
            ->assertSee('Importado')
            ->assertSee('IMP-44')
            ->assertSee('Técnico de prueba')
            ->assertSee('Registrada')
            ->assertDontSee('Costo total interno')
            ->assertDontSee('Ratio interno');

        $jefeOtraSucursal = $this->crearUsuario('jefe_taller', 'CBB');
        $this->actingAs($jefeOtraSucursal)
            ->get(route('ordenes-servicio.documentos.show', [$orden, $cierre]))
            ->assertNotFound();

        $cierre->update(['documento_snapshot' => ['alterado' => true]]);
        $this->actingAs($jefe)
            ->get(route('ordenes-servicio.documentos.show', [$orden, $cierre->fresh()]))
            ->assertStatus(409);
    }

    public function test_ratio_inferior_requiere_aprobacion_independiente_del_gerente(): void
    {
        [$jefe, , $orden] = $this->crearOrdenEnMantenimiento();
        $this->guardarCosto($jefe, $orden, 600);

        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.preparar-cierre', $orden))
            ->assertRedirect();
        $this->assertLessThan(
            2,
            (float) $orden->fresh()->indicador_beneficio
        );

        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.cerrar', $orden->fresh()))
            ->assertSessionHasErrors('indicador');
        $this->assertSame(0, OrdenServicioCierre::count());

        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.excepcion-ratio.solicitar', $orden), [
                'motivo' => 'El cliente autorizó un trabajo estratégico con margen excepcional.',
            ])
            ->assertRedirect();
        $solicitud = OrdenServicioAprobacionRatio::firstOrFail();
        $this->assertSame(OrdenServicioAprobacionRatio::PENDIENTE, $solicitud->estado);
        $this->assertFalse($jefe->tienePermiso('ordenes_servicio.aprobar_excepcion_ratio'));

        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.excepcion-ratio.resolver', [$orden, $solicitud]), [
                'decision' => OrdenServicioAprobacionRatio::APROBADA,
            ])
            ->assertForbidden();

        $gerenteOtraSucursal = $this->crearUsuario('gerente_general', 'CBB');
        $this->actingAs($gerenteOtraSucursal)
            ->post(route('ordenes-servicio.excepcion-ratio.resolver', [$orden, $solicitud]), [
                'decision' => OrdenServicioAprobacionRatio::APROBADA,
            ])
            ->assertNotFound();

        $gerente = $this->crearUsuario('gerente_general', 'LPZ');
        $this->actingAs($gerente)
            ->post(route('ordenes-servicio.excepcion-ratio.resolver', [$orden, $solicitud]), [
                'decision' => OrdenServicioAprobacionRatio::APROBADA,
                'observacion' => 'Aprobación gerencial de prueba.',
            ])
            ->assertRedirect();
        $this->assertSame(
            OrdenServicioAprobacionRatio::APROBADA,
            $solicitud->fresh()->estado
        );

        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.cerrar', $orden->fresh()))
            ->assertRedirect();
        $this->assertSame(
            $solicitud->id,
            OrdenServicioCierre::firstOrFail()->aprobacion_ratio_id
        );
    }

    public function test_no_prepara_cierre_con_ampliacion_activa_o_sin_costo(): void
    {
        [$jefe, , $orden] = $this->crearOrdenEnMantenimiento();
        $orden->update([
            'diagnostico_actual' => 'Diagnóstico final registrado.',
            'antecedentes_servicio' => 'Solicitud del cliente.',
            'acciones_realizadas' => 'Mantenimiento autorizado realizado.',
            'conclusiones_servicio' => 'Verificación completa.',
            'recomendaciones' => 'Revisión periódica.',
            'repuestos_utilizados' => 'Sin repuestos adicionales.',
        ]);

        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.preparar-cierre', $orden))
            ->assertSessionHasErrors('costo_total_interno');

        $this->guardarCosto($jefe, $orden, 409.75);
        $this->actingAs($jefe)
            ->post(route('proformas.ampliacion.crear', $orden->fresh()))
            ->assertRedirect();

        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.preparar-cierre', $orden->fresh()))
            ->assertSessionHasErrors('proformas');
        $this->assertSame(
            OrdenServicio::EN_MANTENIMIENTO,
            $orden->fresh()->estado
        );
    }

    public function test_no_prepara_cierre_con_costo_menor_a_repuestos_conocidos(): void
    {
        [$jefe, $proforma, $orden] = $this->crearOrdenEnMantenimiento();
        $repuesto = $proforma->items->firstWhere('tipo', 'repuesto');
        $repuesto->update(['costo_compra_unitario' => 300]);
        $this->guardarCosto($jefe, $orden, 500);

        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.preparar-cierre', $orden->fresh()))
            ->assertSessionHasErrors('costo_total_interno');
        $this->assertSame(OrdenServicio::EN_MANTENIMIENTO, $orden->fresh()->estado);
    }

    public function test_excepcion_rechazada_no_se_repite_sin_cambiar_la_os(): void
    {
        [$jefe, , $orden] = $this->crearOrdenEnMantenimiento();
        $this->guardarCosto($jefe, $orden, 600);
        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.preparar-cierre', $orden->fresh()))
            ->assertRedirect();
        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.excepcion-ratio.solicitar', $orden->fresh()), [
                'motivo' => 'Solicitud que será rechazada por Gerencia.',
            ])
            ->assertRedirect();

        $solicitud = OrdenServicioAprobacionRatio::firstOrFail();
        $gerente = $this->crearUsuario('gerente_general', 'LPZ');
        $this->actingAs($gerente)
            ->post(route('ordenes-servicio.excepcion-ratio.resolver', [$orden, $solicitud]), [
                'decision' => OrdenServicioAprobacionRatio::RECHAZADA,
                'observacion' => 'Debe corregirse la condición económica.',
            ])
            ->assertRedirect();

        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.excepcion-ratio.solicitar', $orden->fresh()), [
                'motivo' => 'Misma condición sin cambios.',
            ])
            ->assertSessionHasErrors('indicador');
        $this->assertSame(1, OrdenServicioAprobacionRatio::count());
    }

    public function test_todas_las_mutaciones_de_cierre_exigen_su_permiso(): void
    {
        [$jefe, $proforma, $orden] = $this->crearOrden();
        $consulta = $this->crearUsuario('consulta', 'LPZ');
        $solicitud = OrdenServicioAprobacionRatio::create([
            'orden_servicio_id' => $orden->id,
            'proforma_final_id' => $proforma->id,
            'solicitada_por' => $jefe->id,
            'total_final' => 100,
            'costo_total_interno' => 100,
            'indicador_beneficio' => 1,
            'umbral_beneficio' => 2,
            'motivo' => 'Solicitud creada para comprobar permisos.',
            'estado' => OrdenServicioAprobacionRatio::PENDIENTE,
        ]);

        $this->actingAs($consulta)
            ->get(route('ordenes-servicio.edit', $orden))
            ->assertForbidden();
        $this->actingAs($consulta)
            ->put(route('ordenes-servicio.update', $orden), [])
            ->assertForbidden();
        $this->actingAs($consulta)
            ->post(route('ordenes-servicio.iniciar-mantenimiento', $orden))
            ->assertForbidden();
        $this->actingAs($consulta)
            ->post(route('ordenes-servicio.preparar-cierre', $orden))
            ->assertForbidden();
        $this->actingAs($consulta)
            ->post(route('ordenes-servicio.cerrar', $orden))
            ->assertForbidden();
        $this->actingAs($consulta)
            ->post(route('ordenes-servicio.excepcion-ratio.solicitar', $orden), [
                'motivo' => 'Intento no autorizado de solicitar excepción.',
            ])
            ->assertForbidden();
        $this->actingAs($consulta)
            ->post(route('ordenes-servicio.excepcion-ratio.resolver', [$orden, $solicitud]), [
                'decision' => OrdenServicioAprobacionRatio::APROBADA,
            ])
            ->assertForbidden();
        $this->actingAs($consulta)
            ->post(route('ordenes-servicio.volver-mantenimiento', $orden), [
                'motivo' => 'Intento no autorizado.',
            ])
            ->assertForbidden();
        $this->actingAs($consulta)
            ->post(route('ordenes-servicio.anular', $orden), [
                'motivo' => 'Intento no autorizado.',
            ])
            ->assertForbidden();
    }

    public function test_reabrir_conserva_cierre_anterior_y_crea_una_nueva_version(): void
    {
        [$jefe, , $orden] = $this->crearOrdenEnMantenimiento();
        $this->guardarCosto($jefe, $orden, 409.75);
        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.preparar-cierre', $orden))
            ->assertRedirect();
        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.cerrar', $orden->fresh()))
            ->assertRedirect();

        $primero = OrdenServicioCierre::firstOrFail();
        $hashOriginal = $primero->documento_hash;
        $snapshotOriginal = $primero->documento_snapshot;

        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.volver-mantenimiento', $orden->fresh()), [
                'motivo' => 'Corrección solicitada antes de facturar.',
            ])
            ->assertRedirect();
        $this->assertSame(
            OrdenServicio::EN_MANTENIMIENTO,
            $orden->fresh()->estado
        );
        $this->assertNotNull($primero->fresh()->reabierta_at);
        $this->assertFalse($orden->fresh()->conformidad_cliente);
        $this->assertNull($orden->fresh()->fecha_entrega_real);

        $this->guardarCosto($jefe, $orden->fresh(), 400);
        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.preparar-cierre', $orden->fresh()))
            ->assertRedirect();
        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.cerrar', $orden->fresh()))
            ->assertRedirect();

        $cierres = OrdenServicioCierre::where('orden_servicio_id', $orden->id)
            ->orderBy('version')
            ->get();
        $this->assertCount(2, $cierres);
        $this->assertSame([1, 2], $cierres->pluck('version')->all());
        $this->assertSame($hashOriginal, $cierres->first()->documento_hash);
        $this->assertSame($snapshotOriginal, $cierres->first()->documento_snapshot);
        $this->assertNotSame(
            $cierres->first()->documento_hash,
            $cierres->last()->documento_hash
        );
        $this->actingAs($jefe)
            ->get(route('ordenes-servicio.show', $orden->fresh()))
            ->assertOk()
            ->assertSee('Documento final v1')
            ->assertSee('Documento final v2');
    }

    /**
     * @return array{0: User, 1: Proforma, 2: OrdenServicio}
     */
    protected function crearOrden(string $codigoSucursal = 'LPZ'): array
    {
        $jefe = $this->crearUsuario('jefe_taller', $codigoSucursal);
        $sufijo = strtolower($codigoSucursal);

        $this->actingAs($jefe)
            ->post(route('proformas.store'), $this->payloadProforma([
                'cliente_nit' => 'NIT-CIERRE-'.$sufijo,
                'vehiculo_chasis' => 'CHASIS-CIERRE-'.$sufijo,
                'vehiculo_placa' => 'CIE-'.$sufijo,
            ]))
            ->assertRedirect();
        $proforma = Proforma::where('sucursal_id', $jefe->sucursal_id)
            ->where('etapa_servicio', 'parte_1')
            ->firstOrFail();

        $this->actingAs($jefe)
            ->post(route('proformas.aceptar', $proforma), [
                'referencia' => 'Firma de prueba',
            ])
            ->assertRedirect();
        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.desde-proforma', $proforma->fresh()))
            ->assertRedirect();

        return [
            $jefe,
            $proforma->fresh('items'),
            OrdenServicio::where('proforma_inicial_id', $proforma->id)->firstOrFail(),
        ];
    }

    /**
     * @return array{0: User, 1: Proforma, 2: OrdenServicio}
     */
    protected function crearOrdenEnMantenimiento(): array
    {
        [$jefe, $proforma, $orden] = $this->crearOrden();
        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.iniciar-mantenimiento', $orden))
            ->assertRedirect();

        return [$jefe, $proforma, $orden->fresh()];
    }

    protected function guardarCosto(User $jefe, OrdenServicio $orden, float $costo): void
    {
        $this->actingAs($jefe)
            ->put(route('ordenes-servicio.update', $orden), $this->payloadOrden($orden, [
                'costo_total_interno' => $costo,
                'diagnostico_actual' => 'Mantenimiento realizado y verificado.',
                'antecedentes_servicio' => 'El cliente reportó una falla durante el uso.',
                'acciones_realizadas' => 'Se verificó el vehículo y se sustituyó el filtro.',
                'conclusiones_servicio' => 'Se completó el mantenimiento y la verificación final.',
                'repuestos_utilizados' => 'Dos filtros instalados.',
                'recomendaciones' => 'Realizar el siguiente control según kilometraje.',
                'forma_contacto_cliente' => 'whatsapp',
                'numero_orden_cliente' => 'ORDEN-CLIENTE-2026',
                'cliente_email' => 'jefe.taller@cliente.test',
                'vehiculo_cilindrada_cc' => 12777,
                'vehiculo_numero_empresa' => 'INT-44',
                'vehiculo_procedencia' => 'Importado',
                'implemento_numero_empresa' => 'IMP-44',
                'implemento_procedencia' => 'Brasil',
                'fecha_entrega_real' => now()->addDay()->format('Y-m-d'),
                'hora_entrega_real' => '17:30',
                'vehiculo_kilometraje_salida' => 190700,
                'vehiculo_horas_salida' => 1500,
                'jefe_taller_responsable' => 'Jefe de taller de prueba',
                'tecnico_asignado' => 'Técnico de prueba',
                'conformidad_cliente' => 1,
            ]))
            ->assertRedirect();
    }

    protected function payloadOrden(OrdenServicio $orden, array $cambios = []): array
    {
        return array_replace_recursive([
            'lock_version' => $orden->lock_version,
            'nombre' => $orden->nombre,
            'fecha_recepcion' => $orden->fecha_recepcion?->format('Y-m-d'),
            'hora_recepcion' => substr((string) $orden->hora_recepcion, 0, 5),
            'cliente_nombre' => $orden->cliente_nombre,
            'cliente_empresa' => $orden->cliente_empresa,
            'cliente_nit' => $orden->cliente_nit,
            'vehiculo_marca_serie' => $orden->vehiculo_marca_serie,
            'vehiculo_modelo' => $orden->vehiculo_modelo,
            'vehiculo_chasis' => $orden->vehiculo_chasis,
            'vehiculo_placa' => $orden->vehiculo_placa,
            'cantidad_llaves' => $orden->cantidad_llaves,
            'diagnostico_actual' => $orden->diagnostico_actual,
            'recomendaciones' => $orden->recomendaciones,
            'jefe_taller_responsable' => $orden->jefe_taller_responsable,
        ], $cambios);
    }

    protected function payloadProforma(array $cambios = []): array
    {
        return array_replace_recursive([
            'fecha' => now()->format('Y-m-d'),
            'validez_dias' => 10,
            'cliente_nombre' => 'Cliente de cierre',
            'cliente_contacto' => 'Contacto de cierre',
            'cliente_empresa' => 'Empresa de cierre',
            'cliente_nit' => 'NIT-CIERRE',
            'vehiculo_marca_serie' => 'Volvo',
            'vehiculo_modelo' => 'FH',
            'vehiculo_chasis' => 'CHASIS-CIERRE',
            'vehiculo_placa' => 'CIE-100',
            'forma_pago' => 'Contra entrega de la unidad',
            'accion' => 'enviar',
            'items' => [
                'mano_obra_0' => [
                    'tipo' => 'mano_obra',
                    'descripcion' => 'Diagnóstico inicial',
                    'ut' => 1,
                ],
                'repuesto_0' => [
                    'tipo' => 'repuesto',
                    'descripcion' => 'Filtro de prueba',
                    'cantidad' => 2,
                    'unidad' => 'pz',
                    'precio_unitario' => 203.25,
                ],
            ],
        ], $cambios);
    }
}
