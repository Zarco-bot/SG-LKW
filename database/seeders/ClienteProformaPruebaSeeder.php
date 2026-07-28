<?php

namespace Database\Seeders;

use App\Models\Cliente;
use App\Models\Sucursal;
use App\Models\Vehiculo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Datos reutilizables para probar el formulario de Nueva proforma.
 *
 * No se ejecuta desde DatabaseSeeder y está bloqueado fuera de local/testing.
 */
class ClienteProformaPruebaSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException(
                'El cliente Prueba solo puede crearse en local o testing.'
            );
        }

        DB::transaction(function () {
            Sucursal::activas()->orderBy('id')->each(function (Sucursal $sucursal) {
                $cliente = Cliente::withTrashed()->updateOrCreate(
                    [
                        'sucursal_id' => $sucursal->id,
                        'nit' => 'TEST-PROFORMA-'.$sucursal->codigo,
                    ],
                    [
                        'nombre' => 'Prueba',
                        'empresa' => null,
                        'persona_contacto' => 'Contacto de prueba',
                        'celular' => '70000000',
                        'telefono' => '4-4000000',
                        'direccion' => 'Dirección de prueba · '.$sucursal->ciudad,
                        'email' => 'prueba.'.strtolower($sucursal->codigo).'@lkw.local',
                    ]
                );
                if ($cliente->trashed()) {
                    $cliente->restore();
                }

                $vehiculo = Vehiculo::withTrashed()->updateOrCreate(
                    [
                        'sucursal_id' => $sucursal->id,
                        'placa' => 'PRB-'.$sucursal->codigo,
                    ],
                    [
                        'cliente_id' => $cliente->id,
                        'marca_serie' => 'Constellation',
                        'modelo' => '19-320 TITAN',
                        'anio' => 2021,
                        'motor' => 'Cummins ISC',
                        'color' => 'Blanco',
                        'chasis' => 'TEST-PROFORMA-'.$sucursal->codigo.'-001',
                        'kilometraje' => 190658,
                        'numero_empresa' => 'UN-PRUEBA-'.$sucursal->codigo,
                        'procedencia' => 'Bolivia',
                    ]
                );
                if ($vehiculo->trashed()) {
                    $vehiculo->restore();
                }
            });
        });

        $this->command?->info(
            'Cliente Prueba y camión precargado disponibles en LPZ, CBB y SCZ.'
        );
    }
}
