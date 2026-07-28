<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Datos de la primera instalación.
 *
 * No debe ejecutarse como parte de una actualización normal: algunos catálogos
 * tienen valores iniciales que LKW puede personalizar después. Producción usa
 * el comando protegido `lkw:bootstrap-inicial`; los upgrades usan solo migrate.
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
