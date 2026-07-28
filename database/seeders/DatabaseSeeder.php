<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Datos iniciales controlados. Idempotente: `php artisan db:seed` puede
 * ejecutarse sobre una base existente sin duplicar ni pisar personalizaciones.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            SucursalSeeder::class,
            PermisoSeeder::class,
            RolSeeder::class,
            AdminSeeder::class,
            ParametroProformaSeeder::class,
        ]);
    }
}
