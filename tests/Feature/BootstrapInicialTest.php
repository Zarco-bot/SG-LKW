<?php

namespace Tests\Feature;

use App\Models\ParametroProforma;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BootstrapInicialTest extends TestCase
{
    use RefreshDatabase;

    public function test_inicializa_una_base_vacia_y_rechaza_repetir_el_proceso(): void
    {
        $this->vaciarCatalogosIniciales();
        config()->set('lkw.seed_admin.email', 'inicial@lkw.test');
        config()->set('lkw.seed_admin.password', 'TemporalSegura2026');

        $this->artisan('lkw:bootstrap-inicial', ['--confirm' => 'INICIALIZAR'])
            ->assertSuccessful();

        $this->assertSame(3, Sucursal::query()->count());
        $this->assertTrue(Rol::where('slug', 'superadmin')->exists());
        $this->assertTrue(Rol::where('slug', 'jefe_taller')->exists());
        $this->assertTrue(User::where('email', 'inicial@lkw.test')->exists());
        $this->assertSame(1, ParametroProforma::query()->count());

        $this->artisan('lkw:bootstrap-inicial', ['--confirm' => 'INICIALIZAR'])
            ->assertFailed();

        $this->assertSame(1, User::where('email', 'inicial@lkw.test')->count());
    }

    public function test_exige_confirmacion_y_una_contrasena_inicial_segura(): void
    {
        $this->vaciarCatalogosIniciales();
        config()->set('lkw.seed_admin.email', 'inicial@lkw.test');
        config()->set('lkw.seed_admin.password', 'CAMBIAR');

        $this->artisan('lkw:bootstrap-inicial')->assertFailed();
        $this->artisan('lkw:bootstrap-inicial', ['--confirm' => 'INICIALIZAR'])
            ->assertFailed();

        $this->assertSame(0, User::query()->count());
    }

    public function test_en_testing_rechaza_una_base_sin_nombre_de_pruebas(): void
    {
        config()->set('lkw.seed_admin.email', 'inicial@lkw.test');
        config()->set('lkw.seed_admin.password', 'TemporalSegura2026');
        $conexionAnterior = config('database.default');
        $basePgAnterior = config('database.connections.pgsql.database');

        try {
            config()->set('database.default', 'pgsql');
            config()->set('database.connections.pgsql.database', 'sg_lkw');

            $this->artisan('lkw:bootstrap-inicial', ['--confirm' => 'INICIALIZAR'])
                ->assertFailed();
        } finally {
            config()->set('database.default', $conexionAnterior);
            config()->set('database.connections.pgsql.database', $basePgAnterior);
        }
    }

    private function vaciarCatalogosIniciales(): void
    {
        DB::table('user_sucursal')->delete();
        User::query()->forceDelete();
        DB::table('permiso_rol')->delete();
        Rol::query()->forceDelete();
        ParametroProforma::query()->delete();
        Sucursal::query()->forceDelete();
        Permiso::where('slug', '!=', 'ordenes_servicio.aprobar_excepcion_ratio')->delete();
    }
}
