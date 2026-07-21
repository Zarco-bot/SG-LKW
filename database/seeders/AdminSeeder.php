<?php

namespace Database\Seeders;

use App\Models\Rol;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Cuenta inicial de administracion. SIN contrasena por defecto predecible.
 *
 * - Produccion/staging: SEED_ADMIN_PASSWORD es OBLIGATORIA; si falta, aborta.
 * - Desarrollo/pruebas: si no se define, se genera una contrasena ALEATORIA
 *   que se muestra una sola vez en consola.
 * - Exige cambiar la contrasena en el primer ingreso.
 * - Si la cuenta ya existe, nunca se le pisa la contrasena.
 */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('lkw.seed_admin.email');
        $password = config('lkw.seed_admin.password');
        $nombre = config('lkw.seed_admin.name');

        $existente = User::withTrashed()->where('email', $email)->first();

        if (! $password && ! $existente) {
            if (app()->environment(['production', 'staging'])) {
                throw new \RuntimeException(
                    'SEED_ADMIN_PASSWORD no esta definida. En produccion/staging debes '
                    .'configurar SEED_ADMIN_EMAIL y SEED_ADMIN_PASSWORD como variables de '
                    .'entorno antes de ejecutar db:seed. No existen contrasenas por defecto.'
                );
            }

            $password = Str::password(16, letters: true, numbers: true, symbols: false);
            $this->command?->warn('======================================================');
            $this->command?->warn("  Cuenta admin de desarrollo: {$email}");
            $this->command?->warn("  Contrasena temporal (se muestra solo ahora): {$password}");
            $this->command?->warn('  Debera cambiarse en el primer inicio de sesion.');
            $this->command?->warn('======================================================');
        }

        $rol = Rol::where('slug', 'superadmin')->first();
        $sucursal = Sucursal::where('codigo', 'LPZ')->first();

        if ($existente) {
            $existente->update([
                'rol_id' => $rol?->id,
                'activo' => true,
            ]);

            return;
        }

        User::create([
            'name' => $nombre,
            'email' => $email,
            'password' => Hash::make($password),
            'rol_id' => $rol?->id,
            'sucursal_id' => $sucursal?->id,
            'alcance' => 'nacional',
            'activo' => true,
            'must_change_password' => true,
        ]);
    }
}
