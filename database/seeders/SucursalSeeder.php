<?php

namespace Database\Seeders;

use App\Models\Sucursal;
use Illuminate\Database\Seeder;

/**
 * Las tres sucursales de LKW Bolivia. Idempotente.
 * [PENDIENTE LKW] direccion y telefono reales de cada sucursal.
 */
class SucursalSeeder extends Seeder
{
    public function run(): void
    {
        $sucursales = [
            ['codigo' => 'LPZ', 'nombre' => 'LKW La Paz',     'ciudad' => 'La Paz'],
            ['codigo' => 'CBB', 'nombre' => 'LKW Cochabamba', 'ciudad' => 'Cochabamba'],
            ['codigo' => 'SCZ', 'nombre' => 'LKW Santa Cruz', 'ciudad' => 'Santa Cruz'],
        ];

        foreach ($sucursales as $datos) {
            Sucursal::withTrashed()->updateOrCreate(
                ['codigo' => $datos['codigo']],
                $datos + ['activo' => true, 'deleted_at' => null]
            );
        }
    }
}
