<?php

namespace Tests\Unit;

use App\Models\Rol;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Logica de autorizacion por sucursal del modelo User (pruebas unitarias).
 */
class UsuarioAutorizacionTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function usuario(string $rolSlug, string $cod): User
    {
        return User::create([
            'name' => 'x', 'email' => uniqid().'@lkw.test', 'password' => 'x',
            'rol_id' => Rol::where('slug', $rolSlug)->first()->id,
            'sucursal_id' => Sucursal::where('codigo', $cod)->first()->id,
            'activo' => true,
        ]);
    }

    public function test_usuario_local_solo_autoriza_su_sucursal(): void
    {
        $u = $this->usuario('tecnico', 'LPZ');
        $this->assertTrue($u->puedeUsarSucursal(Sucursal::where('codigo', 'LPZ')->first()->id));
        $this->assertFalse($u->puedeUsarSucursal(Sucursal::where('codigo', 'CBB')->first()->id));
        $this->assertCount(1, $u->sucursalesAutorizadas());
    }

    public function test_usuario_nacional_autoriza_las_tres(): void
    {
        $u = $this->usuario('gerente_general', 'SCZ');
        $this->assertTrue($u->esNacional());
        $this->assertCount(3, $u->sucursalesAutorizadas());
        $this->assertTrue($u->puedeUsarSucursal(Sucursal::where('codigo', 'LPZ')->first()->id));
    }

    public function test_sucursal_adicional_amplia_las_autorizadas_de_un_local(): void
    {
        $u = $this->usuario('tecnico', 'LPZ');   // local
        $u->sucursalesAdicionales()->attach(Sucursal::where('codigo', 'CBB')->first()->id);

        $this->assertTrue($u->puedeUsarSucursal(Sucursal::where('codigo', 'CBB')->first()->id));
        $this->assertFalse($u->puedeUsarSucursal(Sucursal::where('codigo', 'SCZ')->first()->id));
    }

    public function test_cuenta_desactivada_no_tiene_permisos(): void
    {
        $u = $this->usuario('superadmin', 'LPZ');
        $this->assertTrue($u->tienePermiso('usuarios.crear'));
        $u->update(['activo' => false]);
        $this->assertFalse($u->fresh()->tienePermiso('usuarios.crear'));
    }

    public function test_sucursal_inactiva_no_es_autorizada(): void
    {
        $u = $this->usuario('gerente_general', 'LPZ'); // nacional
        Sucursal::where('codigo', 'CBB')->first()->update(['activo' => false]);
        $this->assertFalse($u->puedeUsarSucursal(Sucursal::where('codigo', 'CBB')->first()->id));
        $this->assertCount(2, $u->sucursalesAutorizadas());
    }
}
