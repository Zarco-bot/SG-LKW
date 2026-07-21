<?php

namespace Tests\Feature;

use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Sucursal;
use App\Models\User;
use Database\Seeders\RolSeeder;
use Illuminate\Support\Facades\Schema;

/**
 * Instalacion y migracion desde cero + seeders repetibles.
 */
class InstalacionTest extends Fase0TestCase
{
    public function test_las_migraciones_crean_las_tablas_fundacionales(): void
    {
        foreach ([
            'sucursales', 'roles', 'permisos', 'permiso_rol', 'users',
            'user_sucursal', 'password_reset_tokens', 'sessions', 'auditoria',
        ] as $tabla) {
            $this->assertTrue(Schema::hasTable($tabla), "Falta la tabla {$tabla}");
        }
    }

    public function test_existen_las_tres_sucursales(): void
    {
        $this->assertEqualsCanonicalizing(['CBB', 'LPZ', 'SCZ'], Sucursal::pluck('codigo')->all());
    }

    public function test_existen_los_perfiles_iniciales(): void
    {
        foreach (array_keys(RolSeeder::PERFILES) as $slug) {
            $this->assertNotNull(Rol::where('slug', $slug)->first(), "Falta el rol {$slug}");
        }
        $this->assertTrue($this->rol('superadmin')->es_sistema);
    }

    public function test_catalogo_de_permisos_sembrado(): void
    {
        $this->assertNotNull(Permiso::where('slug', 'usuarios.crear')->first());
        $this->assertNotNull(Permiso::where('slug', 'auditoria.ver')->first());
    }

    public function test_cuenta_admin_con_hash_y_cambio_forzado(): void
    {
        $admin = User::where('email', 'admin@lkw.local')->first();
        $this->assertNotNull($admin);
        $this->assertTrue($admin->esSuperadmin());
        $this->assertTrue((bool) $admin->must_change_password);
        $this->assertStringStartsWith('$2y$', $admin->password);
        $this->assertNotSame('ClaveDesarrollo.Test123', $admin->password);
    }

    public function test_los_seeders_son_idempotentes(): void
    {
        $this->seed();
        $this->assertSame(3, Sucursal::count());
        $this->assertSame(count(RolSeeder::PERFILES), Rol::count());
        $this->assertSame(1, User::where('email', 'admin@lkw.local')->count());
    }
}
