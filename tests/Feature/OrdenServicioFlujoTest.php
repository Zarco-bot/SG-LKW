<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\OrdenServicio;
use App\Models\Proforma;
use App\Models\ProformaItem;
use App\Models\User;
use App\Models\Vehiculo;
use Database\Seeders\ClienteProformaPruebaSeeder;
use Database\Seeders\OrdenServicioPruebaSeeder;

class OrdenServicioFlujoTest extends Fase0TestCase
{
    public function test_cliente_prueba_esta_disponible_en_las_tres_sucursales(): void
    {
        $this->seed(ClienteProformaPruebaSeeder::class);
        $this->seed(ClienteProformaPruebaSeeder::class);

        $this->assertDatabaseCount('clientes', 3);
        $this->assertDatabaseCount('vehiculos', 3);

        foreach (['LPZ', 'CBB', 'SCZ'] as $codigo) {
            $jefe = $this->crearUsuario('jefe_taller', $codigo);
            $this->actingAs($jefe)
                ->get(route('proformas.create'))
                ->assertOk()
                ->assertSee('Prueba')
                ->assertSee('PRB-'.$codigo);
        }
    }

    public function test_seeder_crea_una_orden_prueba_idempotente_y_seleccionable(): void
    {
        $this->seed(OrdenServicioPruebaSeeder::class);
        $this->seed(OrdenServicioPruebaSeeder::class);

        $this->assertSame(1, OrdenServicio::where('es_prueba', true)->count());
        $this->assertSame(2, Proforma::where('es_prueba', true)->count());

        $orden = OrdenServicio::with('proformas')->where('es_prueba', true)->firstOrFail();
        $this->assertSame('CBB', $orden->sucursal->codigo);
        $this->assertSame('OS-PRUEBA-CBB-0001', $orden->numero);
        $this->assertSame(OrdenServicio::EN_MANTENIMIENTO, $orden->estado);
        $this->assertCount(2, $orden->proformas);

        $jefeCbb = $this->crearUsuario('jefe_taller', 'CBB');
        $this->actingAs($jefeCbb)
            ->get(route('ordenes-servicio.index'))
            ->assertOk()
            ->assertSee('Orden de servicio prueba')
            ->assertSee('OS-PRUEBA-CBB-0001');

        $this->actingAs($jefeCbb)
            ->get(route('ordenes-servicio.show', $orden))
            ->assertOk()
            ->assertSee('Esta orden está preparada para probar el recorrido')
            ->assertSee('PF-DEMO-CBB-0002')
            ->assertSee('2.524,05')
            ->assertSee('466,50');
    }

    public function test_orden_de_servicio_respeta_permiso_y_sucursal_activa(): void
    {
        $this->seed(OrdenServicioPruebaSeeder::class);
        $orden = OrdenServicio::where('es_prueba', true)->firstOrFail();

        $jefeLpz = $this->crearUsuario('jefe_taller', 'LPZ');
        $this->actingAs($jefeLpz)
            ->get(route('ordenes-servicio.show', $orden))
            ->assertNotFound();

        $consultaCbb = $this->crearUsuario('consulta', 'CBB');
        $this->actingAs($consultaCbb)
            ->get(route('ordenes-servicio.index'))
            ->assertForbidden();
    }

    public function test_contacto_abre_una_sola_os_y_aceptacion_habilita_mantenimiento(): void
    {
        $jefe = $this->crearUsuario('jefe_taller', 'LPZ');

        $this->actingAs($jefe)
            ->post(route('proformas.store'), $this->payloadProforma())
            ->assertRedirect();
        $proforma = Proforma::firstOrFail();

        $this->actingAs($jefe)
            ->post(route('proformas.aceptar', $proforma), ['referencia' => 'Firma de prueba'])
            ->assertRedirect();

        $this->actingAs($jefe)
            ->get(route('proformas.show', $proforma->fresh()))
            ->assertOk()
            ->assertSee('Volver al expediente');

        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.desde-proforma', $proforma))
            ->assertRedirect();

        $orden = OrdenServicio::firstOrFail();
        $this->assertSame('OS-LPZ-'.now()->year.'-0001', $orden->numero);
        $this->assertSame(OrdenServicio::ABIERTA, $orden->estado);
        $this->assertSame($proforma->id, $orden->proforma_inicial_id);
        $this->assertSame($orden->id, $proforma->fresh()->orden_servicio_id);

        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.desde-proforma', $proforma->fresh()))
            ->assertRedirect(route('ordenes-servicio.show', $orden));
        $this->assertSame(1, OrdenServicio::count());
    }

    public function test_ampliacion_de_parte_dos_es_acumulativa_y_conserva_linaje_y_precio(): void
    {
        [$jefe, $inicial, $orden] = $this->crearOrdenDesdeParteUno();
        $itemsIniciales = $inicial->items()->orderBy('id')->get();
        $this->assertNotEmpty($itemsIniciales);

        // Una nueva tarifa solo debe aplicarse a trabajos nuevos. Lo que el
        // cliente ya firmó conserva exactamente el precio histórico.
        $gerente = $this->crearUsuario('gerente_general');
        $this->actingAs($gerente)
            ->put(route('admin.parametros-proforma.update'), [
                'costo_por_ut' => 500,
                'umbral_beneficio' => 2,
            ])->assertRedirect();

        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.iniciar-mantenimiento', $orden))
            ->assertRedirect();
        $this->actingAs($jefe)
            ->post(route('proformas.ampliacion.crear', $orden->fresh()))
            ->assertRedirect();

        $ampliacion = $this->ampliacionDe($orden);
        $heredados = $ampliacion->items()->where('es_heredado', true)->orderBy('id')->get();

        $this->assertSame('parte_2', $ampliacion->etapa_servicio);
        $this->assertSame(2, $ampliacion->revision);
        $this->assertSame(Proforma::BORRADOR, $ampliacion->estado);
        $this->assertSame('500.00', $ampliacion->costo_por_ut_snapshot);
        $this->assertCount($itemsIniciales->count(), $heredados);
        $this->assertEqualsCanonicalizing(
            $itemsIniciales->pluck('id')->all(),
            $heredados->pluck('item_origen_id')->all()
        );

        foreach ($heredados as $heredado) {
            $origen = $itemsIniciales->firstWhere('id', $heredado->item_origen_id);
            $this->assertNotNull($origen);
            $this->assertSame('aceptado', $heredado->decision_cliente);
            $this->assertSame(
                $origen->precio_unitario,
                $heredado->precio_unitario,
                'Una ampliación no puede cambiar el precio de un trabajo ya firmado.'
            );
            $this->assertSame($origen->total, $heredado->total);
        }
    }

    public function test_actualiza_ampliacion_por_http_y_conserva_identidad_y_descuento_firmados(): void
    {
        [$jefe, $inicial, $orden] = $this->crearOrdenDesdeParteUno('LPZ', [
            'descuento' => 100,
        ]);
        $this->assertSame('719.50', $inicial->total);

        $otroCliente = Cliente::create([
            'sucursal_id' => $orden->sucursal_id,
            'nombre' => 'Cliente ajeno',
            'nit' => 'NIT-AJENO',
        ]);
        $otroVehiculo = Vehiculo::create([
            'sucursal_id' => $orden->sucursal_id,
            'cliente_id' => $otroCliente->id,
            'marca_serie' => 'Camión ajeno',
            'chasis' => 'CHASIS-AJENO',
            'placa' => 'AJENO-01',
        ]);

        $ampliacion = $this->crearAmpliacion($jefe, $orden);
        $this->actingAs($jefe)
            ->put(
                route('proformas.update', $ampliacion),
                $this->payloadAmpliacion($ampliacion, [
                    // Una petición manipulada no puede cambiar el expediente.
                    'cliente_id' => $otroCliente->id,
                    'vehiculo_id' => $otroVehiculo->id,
                    'cliente_nombre' => 'Nombre manipulado',
                    'vehiculo_placa' => 'MANIPULADA',
                    'descuento' => 0,
                ])
            )
            ->assertRedirect(route('proformas.show', $ampliacion));

        $ampliacion->refresh()->load('items');
        $this->assertSame(Proforma::EN_REVISION, $ampliacion->estado);
        $this->assertSame($orden->cliente_id, $ampliacion->cliente_id);
        $this->assertSame($orden->vehiculo_id, $ampliacion->vehiculo_id);
        $this->assertSame($orden->cliente_nombre, $ampliacion->cliente_nombre);
        $this->assertSame($orden->vehiculo_placa, $ampliacion->vehiculo_placa);
        $this->assertSame('100.00', $ampliacion->descuento);
        // 719,50 ya firmados + 0,5 UT nuevas a Bs. 413 = 926,00.
        $this->assertSame('926.00', $ampliacion->total);
        $this->assertSame(
            $inicial->items()->count(),
            $ampliacion->items->where('es_heredado', true)->count()
        );
        $this->assertDatabaseHas('proforma_items', [
            'proforma_id' => $ampliacion->id,
            'descripcion' => 'Revisión adicional de frenos',
            'es_heredado' => false,
            'total' => 206.50,
        ]);
    }

    public function test_no_permite_reasignar_un_camion_existente_a_otro_cliente(): void
    {
        $jefe = $this->crearUsuario('jefe_taller', 'LPZ');
        $clienteOriginal = Cliente::create([
            'sucursal_id' => $jefe->sucursal_id,
            'nombre' => 'Propietario original',
            'nit' => 'NIT-PROPIETARIO',
        ]);
        $otroCliente = Cliente::create([
            'sucursal_id' => $jefe->sucursal_id,
            'nombre' => 'Otro cliente',
            'nit' => 'NIT-OTRO',
        ]);
        $vehiculo = Vehiculo::create([
            'sucursal_id' => $jefe->sucursal_id,
            'cliente_id' => $clienteOriginal->id,
            'marca_serie' => 'Volvo',
            'chasis' => 'CHASIS-PROPIETARIO',
            'placa' => 'PRO-001',
        ]);

        $this->actingAs($jefe)
            ->post(route('proformas.store'), $this->payloadProforma([
                'cliente_id' => $otroCliente->id,
                'cliente_nombre' => 'Nombre que no debe persistir',
                'cliente_nit' => $otroCliente->nit,
                'vehiculo_id' => $vehiculo->id,
                'vehiculo_chasis' => $vehiculo->chasis,
                'vehiculo_placa' => $vehiculo->placa,
            ]))
            ->assertSessionHasErrors('vehiculo_id');

        $this->assertSame(0, Proforma::count());
        $this->assertSame($clienteOriginal->id, $vehiculo->fresh()->cliente_id);
        $this->assertSame('Otro cliente', $otroCliente->fresh()->nombre);
    }

    public function test_solo_puede_existir_una_ampliacion_activa_por_orden(): void
    {
        [$jefe, , $orden] = $this->crearOrdenDesdeParteUno();

        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.iniciar-mantenimiento', $orden))
            ->assertRedirect();
        $this->actingAs($jefe)
            ->post(route('proformas.ampliacion.crear', $orden->fresh()))
            ->assertRedirect();
        $primera = $this->ampliacionDe($orden);

        $this->actingAs($jefe)
            ->post(route('proformas.ampliacion.crear', $orden))
            ->assertRedirect();

        $this->assertSame(
            1,
            Proforma::where('orden_servicio_id', $orden->id)
                ->where('etapa_servicio', 'parte_2')
                ->whereIn('estado', [Proforma::BORRADOR, Proforma::EN_REVISION])
                ->count()
        );
        $this->assertSame($primera->id, $this->ampliacionDe($orden)->id);
    }

    public function test_parte_dos_acepta_o_rechaza_items_nuevos_sin_cambiar_heredados(): void
    {
        [$jefe, , $orden] = $this->crearOrdenDesdeParteUno();
        $ampliacion = $this->crearAmpliacion($jefe, $orden);
        $heredados = $ampliacion->items()->where('es_heredado', true)->get();

        [$aceptado, $rechazado] = $this->agregarTrabajosNuevos($ampliacion);
        $ampliacion->update([
            'estado' => Proforma::EN_REVISION,
            'enviada_at' => now(),
            'subtotal' => 1319.50,
            'total' => 1319.50,
        ]);

        // Se incluye deliberadamente una decisión maliciosa sobre un heredado:
        // el servidor debe ignorarla y preservar lo firmado anteriormente.
        $decisiones = [
            (string) $heredados->first()->id => 'rechazado',
            (string) $aceptado->id => 'aceptado',
            (string) $rechazado->id => 'rechazado',
        ];

        $this->actingAs($jefe)
            ->post(route('proformas.aceptar', $ampliacion), [
                'referencia' => 'Decisión parcial de prueba',
                'decisiones' => $decisiones,
            ])
            ->assertRedirect(route('proformas.show', $ampliacion));

        $ampliacion->refresh();
        $this->assertSame(Proforma::ACEPTADA, $ampliacion->estado);
        $this->assertSame('aceptado', $aceptado->fresh()->decision_cliente);
        $this->assertSame('rechazado', $rechazado->fresh()->decision_cliente);
        $this->assertSame(
            0,
            ProformaItem::whereIn('id', $heredados->pluck('id'))
                ->where('decision_cliente', '!=', 'aceptado')
                ->count(),
            'Los trabajos heredados no pueden volver a decidirse en una ampliación.'
        );

        $terceraRevision = $this->crearAmpliacion($jefe, $orden);
        $this->assertSame(3, $terceraRevision->revision);
        $this->assertSame($ampliacion->id, $terceraRevision->proforma_anterior_id);
        $this->assertSame($ampliacion->total, $terceraRevision->total);
        $this->assertSame(
            0,
            $terceraRevision->items()
                ->where('descripcion', 'Repuesto adicional no autorizado')
                ->count(),
            'Un trabajo rechazado no debe reaparecer en revisiones posteriores.'
        );
        $this->assertDatabaseHas('proforma_items', [
            'proforma_id' => $terceraRevision->id,
            'descripcion' => 'Alineación adicional',
            'item_origen_id' => $aceptado->id,
            'es_heredado' => true,
            'decision_cliente' => 'aceptado',
        ]);
    }

    public function test_parte_dos_exige_una_decision_para_cada_item_nuevo(): void
    {
        [$jefe, , $orden] = $this->crearOrdenDesdeParteUno();
        $ampliacion = $this->crearAmpliacion($jefe, $orden);
        [$primero, $segundo] = $this->agregarTrabajosNuevos($ampliacion);
        $ampliacion->update([
            'estado' => Proforma::EN_REVISION,
            'enviada_at' => now(),
            'subtotal' => 1319.50,
            'total' => 1319.50,
        ]);

        $this->actingAs($jefe)
            ->post(route('proformas.aceptar', $ampliacion), [
                'decisiones' => [
                    (string) $primero->id => 'aceptado',
                ],
            ])
            ->assertSessionHasErrors('decisiones');

        $this->assertSame(Proforma::EN_REVISION, $ampliacion->fresh()->estado);
        $this->assertSame('pendiente', $primero->fresh()->decision_cliente);
        $this->assertSame('pendiente', $segundo->fresh()->decision_cliente);
        $this->assertDatabaseMissing('proforma_aceptaciones', [
            'proforma_id' => $ampliacion->id,
        ]);
    }

    public function test_total_aprobado_usa_ultima_revision_aceptada_sin_duplicar_documentos(): void
    {
        [$jefe, $inicial, $orden] = $this->crearOrdenDesdeParteUno();
        $this->assertSame('819.50', $inicial->total);

        $ampliacion = $this->crearAmpliacion($jefe, $orden);
        [$aceptado, $rechazado] = $this->agregarTrabajosNuevos($ampliacion);
        $ampliacion->update([
            'estado' => Proforma::EN_REVISION,
            'enviada_at' => now(),
            // Total propuesto: 819,50 heredado + 200 aceptable + 300 rechazable.
            'subtotal' => 1319.50,
            'total' => 1319.50,
        ]);

        $this->actingAs($jefe)
            ->post(route('proformas.aceptar', $ampliacion), [
                'referencia' => 'Aceptación parcial',
                'decisiones' => [
                    (string) $aceptado->id => 'aceptado',
                    (string) $rechazado->id => 'rechazado',
                ],
            ])
            ->assertRedirect();

        // 819,50 ya aprobado + 200 nuevo aceptado = 1.019,50. No debe ser
        // 1.839,00 (P1 + acumulativa) ni incluir los 300 rechazados.
        $this->actingAs($jefe)
            ->get(route('ordenes-servicio.show', $orden))
            ->assertOk()
            ->assertViewHas(
                'totalAprobado',
                fn ($total) => abs((float) $total - 1019.50) < 0.001
            )
            ->assertSee('1.019,50')
            ->assertDontSee('1.839,00');
    }

    public function test_crear_ampliacion_respeta_permiso_sucursal_y_estado_de_la_os(): void
    {
        [$jefeCbb, , $orden] = $this->crearOrdenDesdeParteUno('CBB');

        $this->actingAs($jefeCbb)
            ->post(route('proformas.ampliacion.crear', $orden))
            ->assertStatus(409);

        $jefeLpz = $this->crearUsuario('jefe_taller', 'LPZ');
        $this->actingAs($jefeLpz)
            ->post(route('proformas.ampliacion.crear', $orden))
            ->assertNotFound();

        $consultaCbb = $this->crearUsuario('consulta', 'CBB');
        $this->actingAs($consultaCbb)
            ->post(route('proformas.ampliacion.crear', $orden))
            ->assertForbidden();

        foreach ([OrdenServicio::CERRADA, OrdenServicio::ANULADA] as $estado) {
            $orden->update(['estado' => $estado]);

            $this->actingAs($jefeCbb)
                ->post(route('proformas.ampliacion.crear', $orden->fresh()))
                ->assertStatus(409);

            $this->actingAs($jefeCbb)
                ->get(route('ordenes-servicio.show', $orden->fresh()))
                ->assertOk()
                ->assertDontSee('Nueva proforma adicional');
        }

        $this->assertSame(
            0,
            Proforma::where('orden_servicio_id', $orden->id)
                ->where('etapa_servicio', 'parte_2')
                ->count()
        );
    }

    public function test_lista_para_cierre_bloquea_edicion_anulacion_y_eliminacion_de_ampliaciones(): void
    {
        [$jefe, , $orden] = $this->crearOrdenDesdeParteUno();
        $ampliacion = $this->crearAmpliacion($jefe, $orden);
        $orden->update(['estado' => OrdenServicio::LISTA_CIERRE]);

        $this->actingAs($jefe)
            ->put(
                route('proformas.update', $ampliacion),
                $this->payloadAmpliacion($ampliacion)
            )
            ->assertStatus(409);
        $this->actingAs($jefe)
            ->post(route('proformas.anular', $ampliacion), [
                'motivo' => 'Intento durante cierre',
            ])
            ->assertStatus(409);
        $this->actingAs($jefe)
            ->delete(route('proformas.destroy', $ampliacion))
            ->assertStatus(409);

        $this->assertDatabaseHas('proformas', [
            'id' => $ampliacion->id,
            'estado' => Proforma::BORRADOR,
        ]);
    }

    public function test_vistas_muestran_cta_para_continuar_el_recorrido(): void
    {
        [$jefe, $inicial, $orden] = $this->crearOrdenDesdeParteUno();

        $this->actingAs($jefe)
            ->get(route('proformas.show', $inicial))
            ->assertOk()
            ->assertSee($orden->numero);

        $this->actingAs($jefe)
            ->get(route('ordenes-servicio.show', $orden))
            ->assertOk()
            ->assertSee('Iniciar el mantenimiento')
            ->assertDontSee('Nueva proforma adicional');

        $this->actingAs($jefe)
            ->post(route('ordenes-servicio.iniciar-mantenimiento', $orden))
            ->assertRedirect();
        $this->actingAs($jefe)
            ->get(route('ordenes-servicio.show', $orden->fresh()))
            ->assertOk()
            ->assertSee('Nueva proforma adicional');
    }

    /**
     * @return array{0: User, 1: Proforma, 2: OrdenServicio}
     */
    protected function crearOrdenDesdeParteUno(
        string $codigoSucursal = 'LPZ',
        array $cambiosProforma = []
    ): array {
        $jefe = $this->crearUsuario('jefe_taller', $codigoSucursal);
        $sufijo = strtolower($codigoSucursal);

        $this->actingAs($jefe)
            ->post(route('proformas.store'), $this->payloadProforma([
                'cliente_nit' => 'NIT-OS-'.$sufijo,
                'vehiculo_chasis' => 'CHASIS-OS-'.$sufijo,
                'vehiculo_placa' => 'OS-'.$sufijo,
                ...$cambiosProforma,
            ]))
            ->assertRedirect();

        $proforma = Proforma::where('sucursal_id', $jefe->sucursal_id)
            ->where('etapa_servicio', 'parte_1')
            ->firstOrFail();

        $this->actingAs($jefe)
            ->post(route('proformas.aceptar', $proforma), ['referencia' => 'Firma de prueba'])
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

    protected function crearAmpliacion(User $jefe, OrdenServicio $orden): Proforma
    {
        if ($orden->estado === OrdenServicio::ABIERTA) {
            $this->actingAs($jefe)
                ->post(route('ordenes-servicio.iniciar-mantenimiento', $orden))
                ->assertRedirect();
            $orden->refresh();
        }

        $this->actingAs($jefe)
            ->post(route('proformas.ampliacion.crear', $orden))
            ->assertRedirect();

        return $this->ampliacionDe($orden);
    }

    protected function ampliacionDe(OrdenServicio $orden): Proforma
    {
        return Proforma::with('items')
            ->where('orden_servicio_id', $orden->id)
            ->where('etapa_servicio', 'parte_2')
            ->latest('revision')
            ->firstOrFail();
    }

    /**
     * @return array{0: ProformaItem, 1: ProformaItem}
     */
    protected function agregarTrabajosNuevos(Proforma $ampliacion): array
    {
        $aceptado = $ampliacion->items()->create([
            'tipo' => 'servicio_tercero',
            'posicion' => ((int) $ampliacion->items()
                ->where('tipo', 'servicio_tercero')->max('posicion')) + 1,
            'descripcion' => 'Alineación adicional',
            'cantidad' => 1,
            'unidad' => 'servicio',
            'precio_unitario' => 200,
            'total' => 200,
            'item_origen_id' => null,
            'es_heredado' => false,
            'decision_cliente' => 'pendiente',
        ]);

        $rechazado = $ampliacion->items()->create([
            'tipo' => 'repuesto',
            'posicion' => ((int) $ampliacion->items()
                ->where('tipo', 'repuesto')->max('posicion')) + 1,
            'descripcion' => 'Repuesto adicional no autorizado',
            'cantidad' => 1,
            'unidad' => 'pz',
            'precio_unitario' => 300,
            'total' => 300,
            'item_origen_id' => null,
            'es_heredado' => false,
            'decision_cliente' => 'pendiente',
        ]);

        return [$aceptado, $rechazado];
    }

    protected function payloadAmpliacion(
        Proforma $ampliacion,
        array $cambios = []
    ): array {
        return array_replace_recursive([
            'fecha' => now()->format('Y-m-d'),
            'validez_dias' => $ampliacion->validez_dias,
            'referencia_os' => $ampliacion->referencia_os,
            'cliente_id' => $ampliacion->cliente_id,
            'cliente_nombre' => $ampliacion->cliente_nombre,
            'cliente_empresa' => $ampliacion->cliente_empresa,
            'cliente_contacto' => $ampliacion->cliente_contacto,
            'cliente_nit' => $ampliacion->cliente_nit,
            'cliente_celular' => $ampliacion->cliente_celular,
            'cliente_telefono' => $ampliacion->cliente_telefono,
            'cliente_direccion' => $ampliacion->cliente_direccion,
            'cliente_email' => $ampliacion->cliente_email,
            'vehiculo_id' => $ampliacion->vehiculo_id,
            'vehiculo_marca_serie' => $ampliacion->vehiculo_marca_serie,
            'vehiculo_modelo' => $ampliacion->vehiculo_modelo,
            'vehiculo_anio' => $ampliacion->vehiculo_anio,
            'vehiculo_motor' => $ampliacion->vehiculo_motor,
            'vehiculo_color' => $ampliacion->vehiculo_color,
            'vehiculo_chasis' => $ampliacion->vehiculo_chasis,
            'vehiculo_placa' => $ampliacion->vehiculo_placa,
            'vehiculo_kilometraje' => $ampliacion->vehiculo_kilometraje,
            'implemento_descripcion' => $ampliacion->implemento_descripcion,
            'implemento_marca' => $ampliacion->implemento_marca,
            'implemento_modelo' => $ampliacion->implemento_modelo,
            'implemento_anio' => $ampliacion->implemento_anio,
            'descuento' => $ampliacion->descuento,
            'forma_pago' => $ampliacion->forma_pago,
            'nota_cliente' => $ampliacion->nota_cliente,
            'observaciones_internas' => $ampliacion->observaciones_internas,
            'accion' => 'enviar',
            'items' => [
                'mano_obra_nueva' => [
                    'tipo' => 'mano_obra',
                    'descripcion' => 'Revisión adicional de frenos',
                    'ut' => 0.5,
                ],
            ],
        ], $cambios);
    }

    protected function payloadProforma(array $cambios = []): array
    {
        return array_replace_recursive([
            'fecha' => now()->format('Y-m-d'),
            'validez_dias' => 10,
            'cliente_nombre' => 'Cliente OS',
            'cliente_empresa' => 'Empresa OS',
            'cliente_nit' => 'NIT-OS-100',
            'vehiculo_marca_serie' => 'Volvo',
            'vehiculo_modelo' => 'FH',
            'vehiculo_chasis' => 'CHASIS-OS-100',
            'vehiculo_placa' => 'OS-100',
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
