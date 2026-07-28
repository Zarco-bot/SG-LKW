<?php

namespace Tests\Feature;

use App\Models\Permiso;
use App\Models\Rol;

class MigracionPermisoCierreTest extends Fase0TestCase
{
    public function test_backfill_otorga_solo_al_gerente_sin_revertir_roles_personalizados(): void
    {
        $permiso = Permiso::where('slug', 'ordenes_servicio.aprobar_excepcion_ratio')
            ->firstOrFail();
        $gerente = Rol::where('slug', 'gerente_general')->firstOrFail();
        $jefe = Rol::where('slug', 'jefe_taller')->firstOrFail();

        $gerente->update([
            'nombre' => 'Gerencia personalizada por LKW',
            'alcance' => 'sucursal',
            'activo' => false,
        ]);
        $gerente->permisos()->detach($permiso->id);
        $jefe->permisos()->syncWithoutDetaching([$permiso->id]);

        $migracion = require database_path(
            'migrations/2025_01_01_000022_asegurar_permiso_aprobacion_ratio.php'
        );
        $migracion->up();

        $gerente->refresh();
        $jefe->refresh();
        $this->assertSame('Gerencia personalizada por LKW', $gerente->nombre);
        $this->assertSame('sucursal', $gerente->alcance);
        $this->assertFalse($gerente->activo);
        $this->assertTrue(
            $gerente->permisos()->where('permisos.id', $permiso->id)->exists()
        );
        $this->assertFalse(
            $jefe->permisos()->where('permisos.id', $permiso->id)->exists()
        );
    }
}
