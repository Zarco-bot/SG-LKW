<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Base de las pruebas de la Fase 0: base migrada desde cero y sembrada
 * (3 sucursales, 12 perfiles, permisos y cuenta admin) antes de cada prueba.
 */
abstract class Fase0TestCase extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function sucursal(string $codigo): Sucursal
    {
        return Sucursal::where('codigo', $codigo)->firstOrFail();
    }

    protected function rol(string $slug): Rol
    {
        return Rol::where('slug', $slug)->firstOrFail();
    }

    /**
     * Crea un usuario de prueba con rol y sucursal principal.
     */
    protected function crearUsuario(string $rolSlug, string $codigoSucursal = 'LPZ', array $extra = []): User
    {
        return User::create(array_merge([
            'name' => 'Prueba '.$rolSlug,
            'email' => $rolSlug.'.'.uniqid().'@lkw.test',
            'password' => Hash::make('Secreta.Segura123'),
            'rol_id' => $this->rol($rolSlug)->id,
            'sucursal_id' => $this->sucursal($codigoSucursal)->id,
            'activo' => true,
        ], $extra));
    }

    /**
     * Autentica al usuario Y fija su sucursal principal como activa, para las
     * pruebas de rutas operativas. Las pruebas del flujo de sucursal usan be()
     * cuando necesitan una sesion sin sucursal elegida.
     */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        parent::actingAs($user, $guard);

        if ($user->sucursal_id) {
            $this->withSession(['sucursal_activa_id' => (int) $user->sucursal_id]);
        }

        return $this;
    }
}
