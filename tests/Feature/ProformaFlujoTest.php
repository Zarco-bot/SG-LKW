<?php

namespace Tests\Feature;

use App\Models\ParametroProforma;
use App\Models\Proforma;

class ProformaFlujoTest extends Fase0TestCase
{
    public function test_jefe_de_taller_puede_abrir_el_modulo_y_consulta_no(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');
        $this->actingAs($jefe)
            ->get(route('proformas.index'))
            ->assertOk()
            ->assertSee('Proformas de servicio')
            ->assertSee('Nueva proforma');

        $consulta = $this->crearUsuario('consulta');
        $this->actingAs($consulta)
            ->get(route('proformas.index'))
            ->assertForbidden();
    }

    public function test_guarda_proforma_y_recalcula_totales_en_el_servidor(): void
    {
        $jefe = $this->crearUsuario('jefe_taller', 'LPZ');

        $this->actingAs($jefe)
            ->post(route('proformas.store'), $this->payload())
            ->assertRedirect();

        $proforma = Proforma::with('items')->firstOrFail();
        $this->assertSame('LPZ', $proforma->sucursal->codigo);
        $this->assertSame('PF-LPZ-'.now()->year.'-0001', $proforma->numero);
        $this->assertSame(Proforma::BORRADOR, $proforma->estado);
        $this->assertSame('819.50', $proforma->total);
        $this->assertSame('120.00', $proforma->costo_interno_repuestos);
        $this->assertNull($proforma->indicador_beneficio);
        $this->assertCount(2, $proforma->items);

        $manoObra = $proforma->items->firstWhere('tipo', 'mano_obra');
        $this->assertSame('413.00', $manoObra->precio_unitario);
        $this->assertSame('619.50', $manoObra->total);
    }

    public function test_no_permite_ver_una_proforma_de_otra_sucursal(): void
    {
        $jefeLpz = $this->crearUsuario('jefe_taller', 'LPZ');
        $this->actingAs($jefeLpz)->post(route('proformas.store'), $this->payload());
        $proforma = Proforma::firstOrFail();

        $jefeCbb = $this->crearUsuario('jefe_taller', 'CBB');
        $this->actingAs($jefeCbb)
            ->get(route('proformas.show', $proforma))
            ->assertNotFound();
    }

    public function test_aceptar_bloquea_la_proforma_final_de_la_parte_uno(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');
        $payload = $this->payload(['accion' => 'enviar']);
        $this->actingAs($jefe)->post(route('proformas.store'), $payload);
        $proforma = Proforma::firstOrFail();

        $this->assertSame(Proforma::EN_REVISION, $proforma->estado);
        $this->assertTrue(
            $proforma->items()->where('decision_cliente', 'pendiente')->exists(),
            'Antes del acuerdo, los trabajos de la Parte 1 deben seguir pendientes.'
        );

        $this->actingAs($jefe)
            ->post(route('proformas.aceptar', $proforma), ['referencia' => 'Proforma firmada'])
            ->assertRedirect(route('proformas.show', $proforma));

        $proforma->refresh();
        $this->assertSame(Proforma::ACEPTADA, $proforma->estado);
        $this->assertNotNull($proforma->aceptada_at);
        $this->assertDatabaseHas('proforma_aceptaciones', [
            'proforma_id' => $proforma->id,
            'registrada_por' => $jefe->id,
            'metodo' => 'registro_manual_pendiente',
        ]);
        $this->assertSame(
            0,
            $proforma->items()->where('decision_cliente', '!=', 'aceptado')->count(),
            'La proforma final de Parte 1 representa el acuerdo completo que habilita mantenimiento.'
        );

        $this->actingAs($jefe)
            ->get(route('proformas.show', $proforma))
            ->assertOk()
            ->assertSee('Volver al expediente');

        $this->actingAs($jefe)
            ->put(route('proformas.update', $proforma), $this->payload())
            ->assertStatus(409);
    }

    public function test_nuevo_costo_ut_no_modifica_proformas_anteriores(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');
        $this->actingAs($jefe)->post(route('proformas.store'), $this->payload());
        $primera = Proforma::firstOrFail();
        $this->assertSame('413.00', $primera->costo_por_ut_snapshot);

        $gerente = $this->crearUsuario('gerente_general');
        $this->actingAs($gerente)->put(route('admin.parametros-proforma.update'), [
            'costo_por_ut' => 500,
            'umbral_beneficio' => 2,
        ])->assertRedirect();

        $this->actingAs($jefe)->post(route('proformas.store'), $this->payload([
            'cliente_nit' => '2002',
            'vehiculo_placa' => 'XYZ-202',
            'vehiculo_chasis' => 'CHASIS-202',
        ]));
        $segunda = Proforma::latest('id')->firstOrFail();

        $this->assertSame('413.00', $primera->fresh()->costo_por_ut_snapshot);
        $this->assertSame('500.00', $segunda->costo_por_ut_snapshot);
        $this->assertSame('950.00', $segunda->total);
        $this->assertSame(1, ParametroProforma::whereNull('vigente_hasta')->count());
    }

    public function test_rechaza_totales_que_exceden_la_precision_de_postgresql(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');

        $this->actingAs($jefe)
            ->post(route('proformas.store'), $this->payload([
                'items' => [
                    'repuesto_0' => [
                        'tipo' => 'repuesto',
                        'descripcion' => 'Importe fuera de rango',
                        'cantidad' => 999999,
                        'unidad' => 'pz',
                        'precio_unitario' => 999999999999,
                        'costo_compra_unitario' => 999999999999,
                    ],
                ],
            ]))
            ->assertSessionHasErrors('items');

        $this->assertSame(0, Proforma::count());
    }

    protected function payload(array $cambios = []): array
    {
        return array_replace_recursive([
            'fecha' => now()->format('Y-m-d'),
            'validez_dias' => 10,
            'cliente_nombre' => 'Luis Cárcamo',
            'cliente_empresa' => 'R&M Rigmaster',
            'cliente_contacto' => 'Luis Cárcamo',
            'cliente_nit' => '1023181028',
            'cliente_celular' => '68329676',
            'cliente_email' => 'cliente@lkw.test',
            'vehiculo_marca_serie' => 'Constellation',
            'vehiculo_modelo' => '19-320 Titan',
            'vehiculo_anio' => 2021,
            'vehiculo_chasis' => '9535J8279NR041835',
            'vehiculo_placa' => '5707-GCN',
            'vehiculo_kilometraje' => 190658,
            'forma_pago' => 'Contra entrega de la unidad',
            'descuento' => 0,
            'accion' => 'guardar',
            'items' => [
                'mano_obra_0' => [
                    'tipo' => 'mano_obra',
                    'descripcion' => 'Cambio de parachoque',
                    'ut' => 1.5,
                    // Debe ignorarse y usarse el C/UT histórico del servidor.
                    'precio_unitario' => 1,
                ],
                'repuesto_0' => [
                    'tipo' => 'repuesto',
                    'descripcion' => 'Soporte',
                    'cantidad' => 2,
                    'unidad' => 'pz',
                    'precio_unitario' => 100,
                    'cotizacion_hansa' => 70,
                    'cotizacion_covimor' => 60,
                    'proveedor_elegido' => 'Covimor',
                    'costo_compra_unitario' => 60,
                    'estado_compra' => 'comprar',
                ],
            ],
        ], $cambios);
    }
}
