<?php

namespace Tests\Feature;

/**
 * Endpoint de salud, renderizado de pantallas principales y redirecciones.
 */
class InterfazTest extends Fase0TestCase
{
    public function test_health_responde(): void
    {
        // Endpoint de salud integrado del framework (withRouting health: /health).
        $this->get('/health')->assertOk();
    }

    public function test_raiz_redirige_segun_sesion(): void
    {
        $this->get('/')->assertRedirect(route('login'));

        $user = $this->crearUsuario('consulta');
        $this->actingAs($user)->get('/')->assertRedirect(route('home'));
    }

    public function test_login_se_renderiza(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('Correo electronico')
            ->assertSee('Ingresar');
    }

    public function test_recuperacion_se_renderiza(): void
    {
        $this->get('/password/recuperar')->assertOk()->assertSee('Recuperar');
    }

    public function test_home_renderiza_mi_trabajo_de_hoy(): void
    {
        $admin = $this->crearUsuario('superadmin');
        $this->actingAs($admin)->get('/home')->assertOk()
            ->assertSee('Mi trabajo de hoy')
            ->assertSee('Proformas')
            ->assertSee('Módulo funcional')
            ->assertSee('Disponible en una fase posterior');
    }

    public function test_formulario_de_proforma_reune_la_hoja_en_una_pagina(): void
    {
        $usuario = $this->crearUsuario('jefe_taller');

        $this->actingAs($usuario)->get(route('proformas.create'))->assertOk()
            ->assertSee('PROFORMA DE SERVICIO')
            ->assertSee('Servicio de Mano de Obra-LKW')
            ->assertSee('Información interna de compras')
            ->assertSee('Guardar borrador');
    }

    public function test_api_v1_ping(): void
    {
        $this->getJson('/api/v1/ping')->assertOk()->assertJson(['version' => 'v1', 'fase' => 0]);
    }
}
