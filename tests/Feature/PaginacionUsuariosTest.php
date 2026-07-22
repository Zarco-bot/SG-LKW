<?php

namespace Tests\Feature;

/**
 * La lista de usuarios se pagina (15 por pagina) y debe renderizar la vista de
 * paginacion propia (vendor.pagination.lkw). Antes fallaba con
 * "View [vendor.pagination.lkw] not found"; esta prueba evita esa regresion.
 */
class PaginacionUsuariosTest extends Fase0TestCase
{
    public function test_la_lista_de_usuarios_renderiza_la_paginacion(): void
    {
        $admin = $this->crearUsuario('superadmin', 'LPZ');

        // Mas de 15 usuarios en la sucursal activa => al menos 2 paginas.
        for ($i = 0; $i < 20; $i++) {
            $this->crearUsuario('tecnico', 'LPZ');
        }

        $respuesta = $this->actingAs($admin)->get('/admin/usuarios');

        $respuesta->assertOk();
        // Se renderiza la navegacion de paginacion propia (no la vista por defecto).
        $respuesta->assertSee('aria-label="Paginacion de resultados"', false);
        $respuesta->assertSee('Siguiente', false);
        $respuesta->assertSee('page=2', false);
    }

    public function test_la_segunda_pagina_muestra_el_enlace_anterior(): void
    {
        $admin = $this->crearUsuario('superadmin', 'LPZ');
        for ($i = 0; $i < 20; $i++) {
            $this->crearUsuario('tecnico', 'LPZ');
        }

        $this->actingAs($admin)->get('/admin/usuarios?page=2')
            ->assertOk()
            ->assertSee('Anterior', false)
            ->assertSee('aria-current="page"', false);
    }
}
