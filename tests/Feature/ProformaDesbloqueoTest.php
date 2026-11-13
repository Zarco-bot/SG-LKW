<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\OrdenServicio;
use App\Models\Proforma;
use App\Models\ProformaItem;
use App\Models\ProformaItemDesbloqueo;
use App\Models\User;

/**
 * Desbloqueo de un trabajo ya aprobado por el cliente.
 *
 * Regla de fondo: lo firmado no se toca. Si hay que cambiarlo, el taller lo
 * solicita y la gerencia lo autoriza; nunca la misma persona. Autorizar no
 * edita el importe: devuelve el trabajo a la ampliación pendiente de decisión.
 */
class ProformaDesbloqueoTest extends Fase0TestCase
{
    public function test_el_permiso_existe_y_separa_funciones(): void
    {
        $this->assertDatabaseHas('permisos', ['slug' => 'proformas.desbloquear_aprobado']);

        $jefe = $this->crearUsuario('jefe_taller');
        $gerente = $this->crearUsuario('gerente_general');

        $this->assertFalse(
            $jefe->can('proformas.desbloquear_aprobado'),
            'El jefe de taller solicita el cambio, pero no puede autorizarlo.'
        );
        $this->assertTrue($jefe->can('proformas.editar'));
        $this->assertTrue($gerente->can('proformas.desbloquear_aprobado'));
    }

    public function test_los_trabajos_aprobados_se_muestran_bloqueados_en_la_tabla(): void
    {
        [$jefe, $ampliacion] = $this->ampliacionConHeredado();

        $html = $this->actingAs($jefe)->get(route('proformas.edit', $ampliacion))->assertOk();
        $contenido = $html->getContent();

        // Dentro de la tabla, en verde y con candado.
        $html->assertSee('pf-row-heredada', false);
        $html->assertSee('data-heredado="1"', false);
        $html->assertSee('Aprobado');
        $html->assertSee('pf-pedir-desbloqueo', false);
        // Y sin ningún campo que pueda volver al servidor.
        $heredado = $ampliacion->items()->where('es_heredado', true)->firstOrFail();
        $this->assertStringNotContainsString(
            'value="'.$heredado->descripcion.'"',
            $contenido,
            'Un trabajo heredado no debe viajar como campo editable del formulario.'
        );
    }

    public function test_el_taller_solicita_el_cambio_y_queda_en_auditoria(): void
    {
        [$jefe, $ampliacion] = $this->ampliacionConHeredado();
        $heredado = $ampliacion->items()->where('es_heredado', true)->firstOrFail();

        $this->actingAs($jefe)
            ->post(route('proformas.desbloqueos.solicitar', $ampliacion), [
                'proforma_item_id' => $heredado->id,
                'motivo' => 'El repuesto llegó con otra medida y hay que cambiarlo.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('proforma_item_desbloqueos', [
            'proforma_item_id' => $heredado->id,
            'solicitada_por' => $jefe->id,
            'estado' => ProformaItemDesbloqueo::PENDIENTE,
        ]);
        $this->assertDatabaseHas('auditoria', ['accion' => Auditoria::PROFORMA_DESBLOQUEO_SOLICITADO]);

        // El trabajo sigue bloqueado mientras nadie lo autorice.
        $this->assertTrue((bool) $heredado->fresh()->es_heredado);
    }

    public function test_no_se_puede_solicitar_dos_veces_el_mismo_trabajo(): void
    {
        [$jefe, $ampliacion] = $this->ampliacionConHeredado();
        $heredado = $ampliacion->items()->where('es_heredado', true)->firstOrFail();
        $datos = [
            'proforma_item_id' => $heredado->id,
            'motivo' => 'Motivo suficientemente largo para pasar la validación.',
        ];

        $this->actingAs($jefe)->post(route('proformas.desbloqueos.solicitar', $ampliacion), $datos);
        $this->actingAs($jefe)
            ->post(route('proformas.desbloqueos.solicitar', $ampliacion), $datos)
            ->assertSessionHasErrors('proforma_item_id');

        $this->assertSame(1, ProformaItemDesbloqueo::where('proforma_item_id', $heredado->id)->count());
    }

    public function test_el_jefe_de_taller_no_puede_autorizar(): void
    {
        [$jefe, $ampliacion] = $this->ampliacionConHeredado();
        $solicitud = $this->solicitar($jefe, $ampliacion);

        $this->actingAs($jefe)
            ->post(route('proformas.desbloqueos.resolver', [$ampliacion, $solicitud]), [
                'decision' => 'aprobar',
            ])
            ->assertForbidden();

        $this->assertSame(ProformaItemDesbloqueo::PENDIENTE, $solicitud->fresh()->estado);
    }

    public function test_nadie_autoriza_su_propia_solicitud(): void
    {
        [$jefe, $ampliacion] = $this->ampliacionConHeredado();
        $gerente = $this->crearUsuario('gerente_general');
        $solicitud = $this->solicitar($gerente, $ampliacion);

        $this->actingAs($gerente)
            ->post(route('proformas.desbloqueos.resolver', [$ampliacion, $solicitud]), [
                'decision' => 'aprobar',
            ])
            ->assertSessionHasErrors('decision');

        $this->assertSame(ProformaItemDesbloqueo::PENDIENTE, $solicitud->fresh()->estado);
    }

    public function test_autorizar_devuelve_el_trabajo_a_decision_del_cliente(): void
    {
        [$jefe, $ampliacion] = $this->ampliacionConHeredado();
        $gerente = $this->crearUsuario('gerente_general');
        $solicitud = $this->solicitar($jefe, $ampliacion);
        $heredado = ProformaItem::findOrFail($solicitud->proforma_item_id);

        $this->actingAs($gerente)
            ->post(route('proformas.desbloqueos.resolver', [$ampliacion, $solicitud]), [
                'decision' => 'aprobar',
                'observacion' => 'Autorizado por diferencia de medida.',
            ])
            ->assertRedirect();

        $solicitud->refresh();
        $this->assertSame(ProformaItemDesbloqueo::APROBADA, $solicitud->estado);
        $this->assertSame($gerente->id, (int) $solicitud->resuelta_por);
        $this->assertNotNull($solicitud->resuelta_at);

        // Deja de estar bloqueado y vuelve a necesitar decisión del cliente.
        $heredado->refresh();
        $this->assertFalse((bool) $heredado->es_heredado);
        $this->assertSame('pendiente', $heredado->decision_cliente);
        $this->assertDatabaseHas('auditoria', ['accion' => Auditoria::PROFORMA_DESBLOQUEO_RESUELTO]);
    }

    public function test_rechazar_deja_el_trabajo_bloqueado(): void
    {
        [$jefe, $ampliacion] = $this->ampliacionConHeredado();
        $gerente = $this->crearUsuario('gerente_general');
        $solicitud = $this->solicitar($jefe, $ampliacion);

        $this->actingAs($gerente)
            ->post(route('proformas.desbloqueos.resolver', [$ampliacion, $solicitud]), [
                'decision' => 'rechazar',
                'observacion' => 'El acuerdo se mantiene.',
            ])
            ->assertRedirect();

        $this->assertSame(ProformaItemDesbloqueo::RECHAZADA, $solicitud->fresh()->estado);
        $this->assertTrue(
            (bool) ProformaItem::findOrFail($solicitud->proforma_item_id)->es_heredado
        );
    }

    public function test_aceptar_una_ampliacion_refresca_el_expediente(): void
    {
        [$jefe, $ampliacion] = $this->ampliacionConHeredado();

        // Se añade un trabajo nuevo y se acepta la ampliación.
        $this->actingAs($jefe)->put(route('proformas.update', $ampliacion), [
            'fecha' => now()->format('Y-m-d'),
            'validez_dias' => 10,
            'cliente_nombre' => $ampliacion->cliente_nombre,
            'vehiculo_placa' => $ampliacion->vehiculo_placa,
            'forma_pago' => 'Contra entrega de la unidad',
            'accion' => 'enviar',
            'items' => [
                'mano_obra_0' => [
                    'tipo' => 'mano_obra',
                    'descripcion' => 'Ajuste adicional detectado en taller',
                    'ut' => 2,
                ],
            ],
        ]);

        $ampliacion->refresh();
        $nuevo = $ampliacion->items()->where('es_heredado', false)->firstOrFail();

        $this->actingAs($jefe)->post(route('proformas.aceptar', $ampliacion), [
            'referencia' => 'Confirmado por teléfono',
            'decisiones' => [$nuevo->id => 'aceptado'],
        ]);

        $orden = OrdenServicio::findOrFail($ampliacion->orden_servicio_id);
        $this->assertNotNull(
            $orden->total_final,
            'Al aceptar una ampliación el expediente debe quedar con el total al día.'
        );
        $this->assertEqualsWithDelta(
            (float) $ampliacion->fresh()->total,
            (float) $orden->total_final,
            0.01
        );
    }

    public function test_no_resuelve_una_solicitud_despues_de_aceptar_la_ampliacion(): void
    {
        [$jefe, $ampliacion] = $this->ampliacionConHeredado();
        $gerente = $this->crearUsuario('gerente_general');
        $solicitud = $this->solicitar($jefe, $ampliacion);
        $ampliacion->update(['estado' => Proforma::ACEPTADA]);
        $totalFirmado = $ampliacion->total;

        $this->actingAs($gerente)
            ->post(route('proformas.desbloqueos.resolver', [$ampliacion, $solicitud]), ['decision' => 'aprobar'])
            ->assertStatus(409);

        $this->assertSame(ProformaItemDesbloqueo::PENDIENTE, $solicitud->fresh()->estado);
        $this->assertTrue($ampliacion->items()->firstOrFail()->es_heredado);
        $this->assertSame($totalFirmado, $ampliacion->fresh()->total);
    }

    public function test_no_solicita_ni_resuelve_desbloqueo_cuando_la_os_dejo_mantenimiento(): void
    {
        [$jefe, $ampliacion] = $this->ampliacionConHeredado();
        $gerente = $this->crearUsuario('gerente_general');
        $solicitud = $this->solicitar($jefe, $ampliacion);
        $orden = OrdenServicio::findOrFail($ampliacion->orden_servicio_id);
        $orden->update(['estado' => OrdenServicio::CERRADA]);

        $this->actingAs($jefe)->post(route('proformas.desbloqueos.solicitar', $ampliacion), [
            'proforma_item_id' => $solicitud->proforma_item_id,
            'motivo' => 'Una solicitud tardía no debe cambiar el documento cerrado.',
        ])->assertStatus(409);
        $this->actingAs($gerente)
            ->post(route('proformas.desbloqueos.resolver', [$ampliacion, $solicitud]), ['decision' => 'aprobar'])
            ->assertStatus(409);
        $this->assertTrue($ampliacion->items()->firstOrFail()->es_heredado);
        $this->assertSame(ProformaItemDesbloqueo::PENDIENTE, $solicitud->fresh()->estado);
    }

    public function test_guardar_un_trabajo_desbloqueado_conserva_id_origen_y_autorizacion(): void
    {
        [$jefe, $ampliacion] = $this->ampliacionConHeredado();
        $gerente = $this->crearUsuario('gerente_general');
        $solicitud = $this->solicitar($jefe, $ampliacion);
        $item = ProformaItem::findOrFail($solicitud->proforma_item_id);
        $origen = $item->item_origen_id;
        $this->actingAs($gerente)->post(
            route('proformas.desbloqueos.resolver', [$ampliacion, $solicitud]),
            ['decision' => 'aprobar']
        )->assertRedirect();
        $this->actingAs($jefe)->get(route('proformas.edit', $ampliacion))
            ->assertOk()->assertSee('[id]', false);

        $this->actingAs($jefe)->put(route('proformas.update', $ampliacion), $this->datosEdicion(
            $ampliacion,
            [[
                'id' => $item->id, 'tipo' => 'repuesto', 'descripcion' => 'Soporte corregido autorizado',
                'cantidad' => 2, 'precio_unitario' => 125, 'costo_compra_unitario' => 65,
                'item_origen_id' => 999999, // No se admite procedencia desde el navegador.
            ]],
            'enviar'
        ))->assertSessionHasNoErrors()->assertRedirect();

        $item->refresh();
        $this->assertSame($origen, $item->item_origen_id);
        $this->assertSame('Soporte corregido autorizado', $item->descripcion);
        $this->assertSame('pendiente', $item->decision_cliente);
        $solicitud->refresh();
        $this->assertSame($item->id, $solicitud->proforma_item_id);
        $this->assertSame(ProformaItemDesbloqueo::APROBADA, $solicitud->estado);
        $this->assertSame('Soporte de parachoque', $solicitud->item_snapshot['descripcion']);
        $this->assertSame('100.00', $solicitud->item_snapshot['precio_unitario']);

        $this->actingAs($jefe)->post(route('proformas.aceptar', $ampliacion), [
            'decisiones' => [$item->id => 'aceptado'],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(Proforma::ACEPTADA, $ampliacion->fresh()->estado);
        $this->assertSame('250.00', $ampliacion->fresh()->total);
        $this->assertDatabaseHas('proforma_item_desbloqueos', ['id' => $solicitud->id, 'proforma_item_id' => $item->id]);
    }

    public function test_quitar_un_trabajo_desbloqueado_conserva_copia_y_autorizacion(): void
    {
        [$jefe, $ampliacion] = $this->ampliacionConHeredado();
        $gerente = $this->crearUsuario('gerente_general');
        $solicitud = $this->solicitar($jefe, $ampliacion);
        $idItem = $solicitud->proforma_item_id;
        $this->actingAs($gerente)->post(
            route('proformas.desbloqueos.resolver', [$ampliacion, $solicitud]),
            ['decision' => 'aprobar']
        )->assertRedirect();

        $this->actingAs($jefe)->put(route('proformas.update', $ampliacion),
            $this->datosEdicion($ampliacion, [])
        )->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseMissing('proforma_items', ['id' => $idItem]);
        $solicitud->refresh();
        $this->assertNull($solicitud->proforma_item_id);
        $this->assertSame(ProformaItemDesbloqueo::APROBADA, $solicitud->estado);
        $this->assertSame('Soporte de parachoque', $solicitud->item_snapshot['descripcion']);
        $this->assertNotNull($solicitud->resuelta_at);
    }

    public function test_no_admite_ids_ajenos_heredados_ni_repetidos_al_guardar(): void
    {
        [$jefe, $ampliacion] = $this->ampliacionConHeredado();
        $heredado = $ampliacion->items()->firstOrFail();
        $fila = ['tipo' => 'repuesto', 'descripcion' => 'Intento de cambio', 'cantidad' => 1, 'precio_unitario' => 1];
        foreach ([$heredado->id, $heredado->item_origen_id] as $idAjeno) {
            $this->actingAs($jefe)->put(route('proformas.update', $ampliacion),
                $this->datosEdicion($ampliacion, [array_merge($fila, ['id' => $idAjeno])])
            )->assertSessionHasErrors('items');
        }
        $editable = $ampliacion->items()->create(array_merge($fila, ['posicion' => 2, 'es_heredado' => false]));
        $duplicada = array_merge($fila, ['id' => $editable->id]);
        $this->actingAs($jefe)->put(route('proformas.update', $ampliacion),
            $this->datosEdicion($ampliacion, [$duplicada, $duplicada])
        )->assertSessionHasErrors(['items.0.id', 'items.1.id']);
        $this->assertSame('Soporte de parachoque', $heredado->fresh()->descripcion);
        $this->assertSame(2, $ampliacion->items()->count());
    }

    // ==================== apoyo ====================

    protected function datosEdicion(Proforma $ampliacion, array $items, string $accion = 'guardar'): array
    {
        return [
            'fecha' => today()->format('Y-m-d'), 'validez_dias' => 10,
            'cliente_nombre' => $ampliacion->cliente_nombre,
            'vehiculo_placa' => $ampliacion->vehiculo_placa,
            'forma_pago' => 'Contra entrega', 'accion' => $accion, 'items' => $items,
        ];
    }

    protected function solicitar($usuario, Proforma $ampliacion): ProformaItemDesbloqueo
    {
        $heredado = $ampliacion->items()->where('es_heredado', true)->firstOrFail();

        return ProformaItemDesbloqueo::create([
            'proforma_id' => $ampliacion->id,
            'proforma_item_id' => $heredado->id,
            'solicitada_por' => $usuario->id,
            'motivo' => 'Motivo suficientemente largo para pasar la validación.',
            'estado' => ProformaItemDesbloqueo::PENDIENTE,
        ]);
    }

    /**
     * Parte 1 aceptada, OS abierta, mantenimiento iniciado y una ampliación
     * creada: la ampliación llega con el trabajo anterior ya heredado.
     *
     * @return array{0: User, 1: Proforma}
     */
    protected function ampliacionConHeredado(): array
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
                    'descripcion' => 'Soporte de parachoque',
                    'cantidad' => 2,
                    'unidad' => 'pz',
                    'precio_unitario' => 100,
                    'costo_compra_unitario' => 60,
                    'proveedor_elegido' => 'Covimor',
                ],
            ],
        ]);

        $inicial = Proforma::firstOrFail();
        $this->actingAs($jefe)->post(route('proformas.aceptar', $inicial), ['referencia' => 'Firmada']);
        $this->actingAs($jefe)->post(route('ordenes-servicio.desde-proforma', $inicial));

        $orden = OrdenServicio::firstOrFail();
        $this->actingAs($jefe)->post(route('ordenes-servicio.iniciar-mantenimiento', $orden));
        $this->actingAs($jefe)->post(route('proformas.ampliacion.crear', $orden));

        $ampliacion = Proforma::where('orden_servicio_id', $orden->id)
            ->where('etapa_servicio', 'parte_2')
            ->orderByDesc('revision')
            ->firstOrFail();

        return [$jefe, $ampliacion];
    }
}
