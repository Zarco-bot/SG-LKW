<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Login/logout, contrasena incorrecta, bloqueo tras 5 intentos, cuenta
 * desactivada, invalidacion de sesion y registro publico cerrado.
 */
class AutenticacionTest extends Fase0TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('');
    }

    public function test_login_correcto_redirige_al_selector_de_sucursal(): void
    {
        $u = $this->crearUsuario('jefe_taller');

        $r = $this->post('/login', ['email' => $u->email, 'password' => 'Secreta.Segura123']);

        $r->assertRedirect(route('sucursal.seleccionar'));
        $this->assertAuthenticatedAs($u);
        $this->assertDatabaseHas('auditoria', ['user_id' => $u->id, 'accion' => Auditoria::LOGIN, 'resultado' => 'ok']);
        $this->assertNotNull($u->fresh()->last_login_at);
    }

    public function test_logout_limpia_sesion_y_sucursal(): void
    {
        $u = $this->crearUsuario('jefe_taller');
        $this->actingAs($u)->withSession(['sucursal_activa_id' => $u->sucursal_id]);

        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertNull(session('sucursal_activa_id'));
        $this->assertDatabaseHas('auditoria', ['user_id' => $u->id, 'accion' => Auditoria::LOGOUT]);
    }

    public function test_contrasena_incorrecta_no_entra_y_se_audita(): void
    {
        $u = $this->crearUsuario('tecnico');

        $this->from('/login')->post('/login', ['email' => $u->email, 'password' => 'mala'])
            ->assertRedirect('/login')->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseHas('auditoria', ['accion' => Auditoria::LOGIN_FALLIDO, 'email' => $u->email, 'resultado' => 'fallo']);
    }

    public function test_cuenta_desactivada_no_puede_iniciar_sesion(): void
    {
        $u = $this->crearUsuario('tecnico', 'LPZ', ['activo' => false]);

        $this->post('/login', ['email' => $u->email, 'password' => 'Secreta.Segura123']);
        $this->assertGuest();
    }

    public function test_bloqueo_tras_cinco_intentos_fallidos(): void
    {
        $u = $this->crearUsuario('tecnico');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $u->email, 'password' => 'mala']);
        }

        // El sexto intento, aun con la contrasena correcta, queda bloqueado.
        $this->from('/login')->post('/login', ['email' => $u->email, 'password' => 'Secreta.Segura123'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseHas('auditoria', ['accion' => Auditoria::BLOQUEO_TEMPORAL, 'resultado' => 'bloqueado']);
    }

    public function test_sesion_de_cuenta_desactivada_se_invalida_de_inmediato(): void
    {
        $u = $this->crearUsuario('jefe_taller');
        $this->actingAs($u)->get('/home')->assertOk();

        $u->update(['activo' => false]);

        $this->actingAs($u)->get('/home')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_registro_publico_deshabilitado(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [])->assertNotFound();
    }

    public function test_cambio_obligatorio_de_password_ocurre_antes_del_selector(): void
    {
        $u = $this->crearUsuario('tecnico', 'LPZ', ['must_change_password' => true]);

        // Aunque intente ir al selector, se le exige cambiar la contrasena primero.
        $this->actingAs($u)->get(route('sucursal.seleccionar'))->assertRedirect(route('password.cambio'));
        $this->actingAs($u)->get('/home')->assertRedirect(route('password.cambio'));
    }

    public function test_recuperacion_envia_respuesta_generica(): void
    {
        $u = $this->crearUsuario('consulta');

        // Correo existente e inexistente devuelven el mismo mensaje (no enumera).
        $this->from('/password/recuperar')->post('/password/recuperar', ['email' => $u->email])
            ->assertRedirect('/password/recuperar')->assertSessionHas('success');
        $this->from('/password/recuperar')->post('/password/recuperar', ['email' => 'nadie@lkw.test'])
            ->assertSessionHas('success');
    }
}
