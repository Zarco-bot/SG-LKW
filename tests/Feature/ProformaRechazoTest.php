<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Proforma;
use App\Models\Vehiculo;

class ProformaRechazoTest extends Fase0TestCase
{
    public function test_rechazo_completo_conserva_documento_y_bloquea_aceptacion_posterior(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');
        $this->actingAs($jefe)->post(route('proformas.store'), [
            'fecha' => today()->format('Y-m-d'), 'validez_dias' => 10,
            'cliente_nombre' => 'Cliente rechazo', 'cliente_nit' => 'RECHAZO-01',
            'vehiculo_marca_serie' => 'Volvo', 'vehiculo_modelo' => 'FH',
            'vehiculo_placa' => 'RECH-01', 'vehiculo_chasis' => 'CHASIS-RECH-01',
            'forma_pago' => 'Contra entrega',
            'accion' => 'enviar',
            'items' => [['tipo' => 'mano_obra', 'descripcion' => 'Revisión', 'ut' => 1]],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $proforma = Proforma::firstOrFail();
        $numero = $proforma->numero;
        $this->actingAs($jefe)->post(route('proformas.rechazar', $proforma), [
            'motivo' => 'El cliente no desea realizar el trabajo.',
        ])->assertRedirect(route('proformas.show', $proforma));
        $this->assertSame(Proforma::RECHAZADA, $proforma->fresh()->estado);
        $this->assertSame($numero, $proforma->fresh()->numero);
        $this->assertDatabaseHas('proforma_items', ['proforma_id' => $proforma->id, 'decision_cliente' => 'rechazado']);
        $this->actingAs($jefe)->post(route('proformas.aceptar', $proforma))->assertStatus(409);
        $this->actingAs($jefe)->get(route('proformas.show', $proforma))->assertOk()->assertSee('El cliente rechazó el servicio.');
    }

    public function test_rechazo_no_puede_afectar_documento_de_otra_sucursal(): void
    {
        $jefe = $this->crearUsuario('jefe_taller', 'LPZ');
        $cliente = Cliente::create(['sucursal_id' => $this->sucursal('CBB')->id, 'nombre' => 'Cliente ajeno']);
        $vehiculo = Vehiculo::create(['sucursal_id' => $this->sucursal('CBB')->id,
            'cliente_id' => $cliente->id, 'placa' => 'AJENO-01']);
        $proforma = Proforma::create([
            'sucursal_id' => $this->sucursal('CBB')->id,
            'cliente_id' => $cliente->id, 'vehiculo_id' => $vehiculo->id,
            'creado_por' => $jefe->id, 'gestion' => now()->year,
            'correlativo' => 1, 'numero' => 'PF-CBB-PRUEBA',
            'estado' => Proforma::EN_REVISION, 'fecha' => today(),
            'cliente_nombre' => 'Cliente ajeno', 'costo_por_ut_snapshot' => 413,
            'umbral_beneficio_snapshot' => 2, 'forma_pago' => 'Contra entrega',
        ]);
        $this->actingAs($jefe)->post(route('proformas.rechazar', $proforma), [
            'motivo' => 'Intento de otro taller.',
        ])->assertNotFound();
        $this->assertSame(Proforma::EN_REVISION, $proforma->fresh()->estado);
    }
}
