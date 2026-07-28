<?php

namespace Database\Seeders;

use App\Models\ParametroProforma;
use Illuminate\Database\Seeder;

class ParametroProformaSeeder extends Seeder
{
    public function run(): void
    {
        if (! ParametroProforma::query()->exists()) {
            ParametroProforma::create([
                // Valor utilizado por el archivo de referencia entregado por LKW.
                // El Gerente General puede reemplazarlo desde el sistema.
                'costo_por_ut' => 413,
                'umbral_beneficio' => 2,
                'vigente_desde' => now(),
            ]);
        }
    }
}
