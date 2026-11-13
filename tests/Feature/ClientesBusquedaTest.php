<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Proforma;
use App\Models\Vehiculo;
use Database\Seeders\ClienteProformaPruebaSeeder;

class ClientesBusquedaTest extends Fase0TestCase
{
    public function test_busqueda_de_clientes_limita_resultados_y_aisla_la_sucursal(): void
    {
        $jefe = $this->crearUsuario('jefe_taller');
        for ($i = 0; $i < 25; $i++) {
            $this->cliente('LPZ', ['nombre' => sprintf('Transportista %02d', $i)]);
        }
        $ajeno = $this->cliente('SCZ', ['nombre' => 'Transportista de otra sede']);

        $respuesta = $this->actingAs($jefe)->getJson(route('clientes.buscar', ['q' => 'transportista']))
            ->assertOk()->assertJsonCount(20, 'clientes');
        $this->assertNotContains($ajeno->id, array_column($respuesta->json('clientes'), 'id'));
    }

    public function test_se_busca_por_nombre_empresa_nit_o_placa_sin_importar_mayusculas(): void
    {
        $cliente = $this->cliente('LPZ', ['nombre' => 'Alexey Ejemplo', 'empresa' => 'Rigmaster', 'nit' => 'NIT-4321']);
        $this->vehiculo($cliente, ['placa' => 'XYZ-987']);
        $jefe = $this->crearUsuario('jefe_taller');

        foreach (['alexey', 'RIGMASTER', 'nit-4321', 'xyz-987'] as $termino) {
            $this->actingAs($jefe)->getJson(route('clientes.buscar', ['q' => $termino]))
                ->assertOk()->assertJsonCount(1, 'clientes')
                ->assertJsonPath('clientes.0.id', $cliente->id);
        }
    }

    public function test_los_comodines_se_tratan_como_texto_y_se_excluyen_borrados(): void
    {
        $cliente = $this->cliente('LPZ', ['nombre' => 'Empresa 10%']);
        $this->cliente('LPZ', ['nombre' => 'Empresa normal']);
        $borrado = $this->cliente('LPZ', ['nombre' => 'Empresa borrada 10%']);
        $borrado->delete();

        $this->actingAs($this->crearUsuario('jefe_taller'))
            ->getJson(route('clientes.buscar', ['q' => '10%']))
            ->assertOk()->assertJsonCount(1, 'clientes')
            ->assertJsonPath('clientes.0.id', $cliente->id);
    }

    public function test_busqueda_camiones_limita_a_20_y_no_mezcla_clientes_ni_sucursales(): void
    {
        $cliente = $this->cliente('LPZ');
        for ($i = 0; $i < 25; $i++) {
            $this->vehiculo($cliente, ['placa' => sprintf('BUS-%02d', $i)]);
        }
        $otroCliente = $this->cliente('LPZ');
        $ajeno = $this->vehiculo($otroCliente, ['placa' => 'BUS-AJENO']);
        $sucursalAjena = $this->cliente('SCZ');
        $this->actingAs($this->crearUsuario('jefe_taller'))
            ->getJson(route('clientes.vehiculos', $cliente))
            ->assertOk()->assertJsonCount(20, 'vehiculos')
            ->assertJsonMissing(['id' => $ajeno->id]);
        $this->getJson(route('clientes.vehiculos', $sucursalAjena))->assertNotFound();
    }

    public function test_camiones_se_buscan_por_placa_chasis_y_modelo(): void
    {
        $cliente = $this->cliente('LPZ');
        $vehiculo = $this->vehiculo($cliente, ['placa' => 'PRB-001', 'chasis' => 'CHASIS-999', 'modelo' => 'Titan 19-320']);
        $this->actingAs($this->crearUsuario('jefe_taller'));

        foreach (['prb-001', 'chasis-999', 'TITAN'] as $termino) {
            $this->getJson(route('clientes.vehiculos', ['cliente' => $cliente, 'q' => $termino]))
                ->assertOk()->assertJsonCount(1, 'vehiculos')
                ->assertJsonPath('vehiculos.0.id', $vehiculo->id);
        }
    }

    public function test_busquedas_exigen_autenticacion_permiso_y_sucursal_activa(): void
    {
        $cliente = $this->cliente('LPZ');
        $this->getJson(route('clientes.buscar'))->assertUnauthorized();
        $this->getJson(route('clientes.vehiculos', $cliente))->assertUnauthorized();
        $this->actingAs($this->crearUsuario('consulta'));
        $this->getJson(route('clientes.buscar'))->assertForbidden();
        $this->getJson(route('clientes.vehiculos', $cliente))->assertForbidden();

        $this->actingAs($this->crearUsuario('jefe_taller'))
            ->withSession(['sucursal_activa_id' => null]);
        $this->getJson(route('clientes.buscar'))->assertRedirect(route('sucursal.seleccionar'));
        $this->getJson(route('clientes.vehiculos', $cliente))->assertRedirect(route('sucursal.seleccionar'));
    }

    public function test_formulario_solo_precarga_cliente_seleccionado_y_prueba_con_vehiculos_acotados(): void
    {
        $this->seed(ClienteProformaPruebaSeeder::class);
        $jefe = $this->crearUsuario('jefe_taller');
        $cliente = $this->cliente('LPZ', ['nombre' => 'Cliente seleccionado']);
        $this->cliente('LPZ', ['nombre' => 'Cliente no precargado']);
        for ($i = 0; $i < 25; $i++) {
            $seleccionado = $this->vehiculo($cliente, ['placa' => sprintf('ORD-%02d', $i)]);
        }
        $proforma = Proforma::create([
            'sucursal_id' => $jefe->sucursal_id,
            'cliente_id' => $cliente->id,
            'vehiculo_id' => $seleccionado->id,
            'creado_por' => $jefe->id,
            'gestion' => 2026,
            'correlativo' => 1,
            'numero' => 'PF-ESCALA-1',
            'fecha' => today(),
            'cliente_nombre' => $cliente->nombre,
            'costo_por_ut_snapshot' => 413,
        ]);

        $respuesta = $this->actingAs($jefe)->get(route('proformas.edit', $proforma))->assertOk();
        $clientes = $respuesta->viewData('clientes');
        $this->assertCount(2, $clientes);
        $this->assertTrue($clientes->contains('nombre', 'Prueba'));
        $vehiculos = $clientes->firstWhere('id', $cliente->id)->vehiculos;
        $this->assertCount(20, $vehiculos);
        $this->assertTrue($vehiculos->contains('id', $seleccionado->id));
        $respuesta->assertSee('ORD-24')->assertDontSee('Cliente no precargado');
    }

    private function cliente(string $sucursal, array $datos = []): Cliente
    {
        return Cliente::create(array_merge([
            'sucursal_id' => $this->sucursal($sucursal)->id,
            'nombre' => 'Cliente '.uniqid(),
        ], $datos));
    }

    private function vehiculo(Cliente $cliente, array $datos = []): Vehiculo
    {
        return Vehiculo::create(array_merge([
            'sucursal_id' => $cliente->sucursal_id,
            'cliente_id' => $cliente->id,
            'placa' => 'P-'.uniqid(),
        ], $datos));
    }
}
