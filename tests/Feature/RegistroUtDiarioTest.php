<?php

namespace Tests\Feature;

use App\Models\OrdenServicio;
use App\Models\OrdenServicioCierre;
use App\Models\Proforma;
use App\Models\RegistroUtDiario;

class RegistroUtDiarioTest extends Fase0TestCase
{
    public function test_registra_actualiza_y_elimina_ut_por_fecha_y_tecnico(): void
    {
        [$jefe, $orden] = $this->crearOrden();
        $version = $orden->lock_version;
        $this->actingAs($jefe)->post(route('ordenes-servicio.uts.store', $orden), $this->datos())
            ->assertRedirect(route('ordenes-servicio.uts.index', $orden));
        $registro = $orden->registrosUtDiarios()->firstOrFail();
        $this->assertSame('1.50', $registro->ut);
        $this->assertSame('Técnico de prueba', $registro->tecnico_nombre);
        $this->assertSame($jefe->id, (int) $registro->creado_por);
        $this->assertSame($version + 1, $orden->fresh()->lock_version);
        $this->actingAs($jefe)->get(route('ordenes-servicio.uts.index', $orden))->assertOk()->assertSee('Técnico de prueba');

        $this->actingAs($jefe)->put(route('ordenes-servicio.uts.update', [$orden, $registro]), $this->datos(['ut' => 2.75]))->assertRedirect();
        $this->assertSame('2.75', $registro->fresh()->ut);
        $this->assertDatabaseHas('auditoria', ['accion' => 'ut_diaria_editada']);
        $this->actingAs($jefe)->delete(route('ordenes-servicio.uts.destroy', [$orden, $registro]))->assertRedirect();
        $this->assertDatabaseMissing('registros_ut_diarios', ['id' => $registro->id]);
    }

    public function test_valida_ut_positivas_tecnico_y_fecha_real(): void
    {
        [$jefe, $orden] = $this->crearOrden();
        foreach ([['ut' => -1], ['ut' => 0], ['ut' => 1.234], ['tecnico_nombre' => ''], ['fecha' => 'no-es-fecha'], ['fecha' => today()->addDay()->format('Y-m-d')]] as $invalido) {
            $this->actingAs($jefe)->post(route('ordenes-servicio.uts.store', $orden), $this->datos($invalido))->assertSessionHasErrors(array_key_first($invalido));
        }
        $this->assertSame(0, RegistroUtDiario::count());
    }

    public function test_otra_sucursal_no_puede_consultar_ni_modificar_registros(): void
    {
        [$jefe, $orden] = $this->crearOrden();
        $this->actingAs($jefe)->post(route('ordenes-servicio.uts.store', $orden), $this->datos());
        $registro = $orden->registrosUtDiarios()->firstOrFail();
        $otraSucursal = $this->crearUsuario('jefe_taller', 'CBB');
        $this->actingAs($otraSucursal)->get(route('ordenes-servicio.uts.index', $orden))->assertNotFound();
        $this->actingAs($otraSucursal)->post(route('ordenes-servicio.uts.store', $orden), $this->datos())->assertNotFound();
        $this->actingAs($otraSucursal)->put(route('ordenes-servicio.uts.update', [$orden, $registro]), $this->datos())->assertNotFound();
        $this->actingAs($otraSucursal)->delete(route('ordenes-servicio.uts.destroy', [$orden, $registro]))->assertNotFound();
        $this->assertSame('1.50', $registro->fresh()->ut);
    }

    public function test_no_admite_un_registro_de_otra_orden_en_la_ruta(): void
    {
        [$jefe, $orden] = $this->crearOrden();
        [, $otraOrden] = $this->crearOrden();
        $this->actingAs($jefe)->post(route('ordenes-servicio.uts.store', $otraOrden), $this->datos());
        $registro = $otraOrden->registrosUtDiarios()->firstOrFail();
        $this->actingAs($jefe)->put(route('ordenes-servicio.uts.update', [$orden, $registro]), $this->datos())->assertNotFound();
        $this->actingAs($jefe)->delete(route('ordenes-servicio.uts.destroy', [$orden, $registro]))->assertNotFound();
    }

    public function test_solo_permiso_de_consulta_no_permite_escribir_ut(): void
    {
        [$jefe, $orden] = $this->crearOrden();
        $consulta = $this->crearUsuario('gerente_servicios');
        $this->actingAs($consulta)->get(route('ordenes-servicio.uts.index', $orden))->assertOk()->assertDontSee('Agregar registro');
        $this->actingAs($consulta)->post(route('ordenes-servicio.uts.store', $orden), $this->datos())->assertForbidden();
        $this->actingAs($jefe)->post(route('ordenes-servicio.uts.store', $orden), $this->datos());
        $registro = $orden->registrosUtDiarios()->firstOrFail();
        $this->actingAs($consulta)->put(route('ordenes-servicio.uts.update', [$orden, $registro]), $this->datos())->assertForbidden();
        $this->actingAs($consulta)->delete(route('ordenes-servicio.uts.destroy', [$orden, $registro]))->assertForbidden();
    }

    public function test_cierre_y_anulacion_impiden_todas_las_mutaciones(): void
    {
        [$jefe, $orden] = $this->crearOrden();
        $this->actingAs($jefe)->post(route('ordenes-servicio.uts.store', $orden), $this->datos());
        $registro = $orden->registrosUtDiarios()->firstOrFail();
        foreach ([OrdenServicio::LISTA_CIERRE, OrdenServicio::CERRADA, OrdenServicio::ANULADA] as $estado) {
            $orden->update(['estado' => $estado]);
            $this->actingAs($jefe)->post(route('ordenes-servicio.uts.store', $orden), $this->datos())->assertStatus(409);
            $this->actingAs($jefe)->put(route('ordenes-servicio.uts.update', [$orden, $registro]), $this->datos())->assertStatus(409);
            $this->actingAs($jefe)->delete(route('ordenes-servicio.uts.destroy', [$orden, $registro]))->assertStatus(409);
        }
        $this->assertSame('1.50', $registro->fresh()->ut);
    }

    public function test_la_vista_nacional_consulta_ut_y_bloquea_toda_escritura(): void
    {
        [$jefe, $orden] = $this->crearOrden();
        $this->actingAs($jefe)->post(route('ordenes-servicio.uts.store', $orden), $this->datos())->assertRedirect();
        $registro = $orden->registrosUtDiarios()->firstOrFail();
        $gerente = $this->crearUsuario('gerente_general', 'CBB');
        $this->actingAs($gerente)->post(route('sucursal.guardar'), ['contexto' => 'nacional'])->assertRedirect();
        $this->get(route('ordenes-servicio.uts.index', $orden))->assertOk()
            ->assertSee('Técnico de prueba')->assertDontSee('Agregar registro');
        $this->post(route('ordenes-servicio.uts.store', $orden), $this->datos())->assertForbidden();
        $this->put(route('ordenes-servicio.uts.update', [$orden, $registro]), $this->datos(['ut' => 3]))->assertForbidden();
        $this->delete(route('ordenes-servicio.uts.destroy', [$orden, $registro]))->assertForbidden();
        $this->assertSame('1.50', $registro->fresh()->ut);
    }

    public function test_el_cierre_conserva_las_ut_aunque_se_corrijan_despues_de_reabrir(): void
    {
        [$jefe, $orden] = $this->crearOrden();
        $orden->update([
            'estado' => OrdenServicio::EN_MANTENIMIENTO,
            'fecha_recepcion' => today(),
            'diagnostico_actual' => 'Revisión realizada y verificada.',
            'antecedentes_servicio' => 'Revisión solicitada por el cliente.',
            'acciones_realizadas' => 'Inspección del vehículo.',
            'conclusiones_servicio' => 'Revisión completada.',
            'repuestos_utilizados' => 'No corresponde.',
            'recomendaciones' => 'Realizar el siguiente control programado.',
            'jefe_taller_responsable' => $jefe->name,
            'costo_total_interno' => 100,
        ]);
        $this->actingAs($jefe)->post(route('ordenes-servicio.uts.store', $orden), $this->datos())->assertRedirect();
        $registro = $orden->registrosUtDiarios()->firstOrFail();
        $this->actingAs($jefe)->post(route('ordenes-servicio.preparar-cierre', $orden))->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($jefe)->post(route('ordenes-servicio.cerrar', $orden))->assertRedirect()->assertSessionHasNoErrors();
        $cierre = OrdenServicioCierre::where('orden_servicio_id', $orden->id)->firstOrFail();
        $hashOriginal = $cierre->documento_hash;
        $this->assertSame('Técnico de prueba', data_get($cierre->documento_snapshot, 'servicio.registros_ut_diarios.0.tecnico_nombre'));
        $this->assertEquals(1.5, data_get($cierre->documento_snapshot, 'servicio.registros_ut_diarios.0.ut'));

        $this->actingAs($jefe)->post(route('ordenes-servicio.volver-mantenimiento', $orden), [
            'motivo' => 'Corrección del registro diario de UT por el jefe de taller.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($jefe)->put(route('ordenes-servicio.uts.update', [$orden, $registro]), $this->datos(['ut' => 2.75]))->assertRedirect();
        $this->assertSame('2.75', $registro->fresh()->ut);
        $this->assertSame($hashOriginal, $cierre->fresh()->documento_hash);
        $this->assertEquals(1.5, data_get($cierre->fresh()->documento_snapshot, 'servicio.registros_ut_diarios.0.ut'));
        $this->actingAs($jefe)->get(route('ordenes-servicio.documentos.show', [$orden, $cierre]))->assertOk();
    }

    protected function datos(array $extra = []): array
    {
        return array_merge(['fecha' => today()->format('Y-m-d'), 'tecnico_nombre' => 'Técnico de prueba', 'ut' => 1.5, 'observacion' => 'Revisión del sistema de frenos'], $extra);
    }

    protected function crearOrden(): array
    {
        $jefe = $this->crearUsuario('jefe_taller');
        $placa = 'UT-'.uniqid();
        $this->actingAs($jefe)->post(route('proformas.store'), [
            'fecha' => today()->format('Y-m-d'), 'validez_dias' => 10,
            'cliente_nombre' => 'Cliente UT', 'vehiculo_placa' => $placa,
            'forma_pago' => 'Contra entrega', 'accion' => 'enviar',
            'items' => [['tipo' => 'mano_obra', 'descripcion' => 'Revisión', 'ut' => 2]],
        ])->assertRedirect();
        $proforma = Proforma::where('vehiculo_placa', $placa)->firstOrFail();
        $this->actingAs($jefe)->post(route('proformas.aceptar', $proforma), ['referencia' => 'Prueba aceptada'])->assertRedirect();
        $this->actingAs($jefe)->post(route('ordenes-servicio.desde-proforma', $proforma))->assertRedirect();

        return [$jefe, OrdenServicio::where('proforma_inicial_id', $proforma->id)->firstOrFail()];
    }
}
