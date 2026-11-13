<?php

namespace Tests\Feature;

use App\Models\ParametroProforma;
use App\Models\Proforma;

class ParametrosEconomicosTest extends Fase0TestCase
{
    public function test_conversion_ut_y_factores_se_versionan_sin_cambiar_documentos_anteriores(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');
        $gerente = $this->crearUsuario('gerente_general');
        $this->actingAs($jefe)->post(route('proformas.store'), $this->datos())->assertRedirect();
        $primera = Proforma::firstOrFail();
        $this->actingAs($gerente)->put(route('admin.parametros-proforma.update'), [
            'valor_ut_usd' => 50,
            'tipo_cambio' => 8,
            'costo_por_ut' => 999, // No se confía en la conversión del navegador.
            'umbral_beneficio' => 2,
            'factores_reventa' => ['repuesto' => 1.5, 'traslado' => 1.2],
            'metas_objetivos' => 'Revisar los servicios autorizados semanalmente.',
        ])->assertSessionHasNoErrors();
        $actual = ParametroProforma::actual();
        $this->assertSame('400.00', $actual->costo_por_ut);
        $this->assertSame('50.0000', $actual->valor_ut_usd);
        $this->assertEquals(1.2, $actual->factores_reventa['traslado']);

        $this->actingAs($jefe)->post(route('proformas.store'), $this->datos())->assertRedirect();
        $segunda = Proforma::latest('id')->firstOrFail();
        $this->assertSame('413.00', $primera->fresh()->costo_por_ut_snapshot);
        $this->assertSame('400.00', $segunda->costo_por_ut_snapshot);
        $this->assertEquals(1.5, data_get($segunda->parametros_economicos_snapshot, 'factores_reventa.repuesto'));
        $this->assertNull(data_get($primera->fresh()->parametros_economicos_snapshot, 'valor_ut_usd'));
    }

    public function test_traslado_guarda_importe_y_el_precio_manual_puede_diferir_de_la_sugerencia(): void
    {
        ParametroProforma::actual()->update(['factores_reventa' => ['traslado' => 1.5]]);
        $jefe = $this->crearUsuario('jefe_taller');
        $datos = $this->datos();
        $datos['items'][] = [
            'tipo' => 'traslado', 'descripcion' => 'Transporte autorizado',
            'cantidad' => 2, 'unidad' => 'viaje', 'precio_unitario' => 140,
            'costo_compra_unitario' => 100,
        ];
        $this->actingAs($jefe)->post(route('proformas.store'), $datos)->assertSessionHasNoErrors();
        $proforma = Proforma::firstOrFail();
        $traslado = $proforma->items()->where('tipo', 'traslado')->firstOrFail();
        $this->assertSame('140.00', $traslado->precio_unitario);
        $this->assertSame('280.00', $traslado->total);
        $this->assertSame('100.00', $traslado->costo_compra_unitario);
        $this->assertSame('693.00', $proforma->total);
        $this->actingAs($jefe)->get(route('proformas.edit', $proforma))->assertOk()
            ->assertSee('Gastos de traslado')->assertSee('Usar costo × factor');
    }

    public function test_no_admite_conversion_incompleta_ni_factores_negativos_y_solo_gerencia_edita(): void
    {
        $gerente = $this->crearUsuario('gerente_general');
        $this->actingAs($gerente)->put(route('admin.parametros-proforma.update'), [
            'valor_ut_usd' => 50, 'umbral_beneficio' => 2,
            'factores_reventa' => ['repuesto' => -1],
        ])->assertSessionHasErrors(['tipo_cambio', 'factores_reventa.repuesto']);
        $jefe = $this->crearUsuario('jefe_taller');
        $this->actingAs($jefe)->put(route('admin.parametros-proforma.update'), [
            'costo_por_ut' => 500, 'umbral_beneficio' => 2,
        ])->assertForbidden();
        $this->assertSame('413.00', ParametroProforma::actual()->costo_por_ut);
    }

    private function datos(): array
    {
        return [
            'fecha' => today()->format('Y-m-d'), 'validez_dias' => 10,
            'cliente_nombre' => 'Cliente económico', 'cliente_nit' => 'ECO-01',
            'vehiculo_placa' => 'ECO-01', 'forma_pago' => 'Contra entrega',
            'items' => [['tipo' => 'mano_obra', 'descripcion' => 'Revisión', 'ut' => 1]],
        ];
    }
}
