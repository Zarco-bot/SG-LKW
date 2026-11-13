<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Diagnóstico del entorno de pruebas.
 *
 * Si el entorno no es 'testing', Laravel NO desactiva la verificación CSRF y
 * todo POST responde 419. TestCase comprueba siempre la base segura; este
 * diagnóstico además exige una de las dos configuraciones de la suite:
 * SQLite en memoria o la base PostgreSQL exclusiva lkw_test.
 *
 * Esta prueba deja a la vista qué valores está viendo la aplicación.
 */
class DiagnosticoEntornoTest extends TestCase
{
    public function test_el_entorno_de_pruebas_esta_bien_configurado(): void
    {
        $detalle = sprintf(
            "\n".
            "  app()->environment()      : %s\n".
            "  config('app.env')         : %s\n".
            "  env('APP_ENV')            : %s\n".
            "  \$_ENV['APP_ENV']          : %s\n".
            "  \$_SERVER['APP_ENV']       : %s\n".
            "  getenv('APP_ENV')         : %s\n".
            "  runningUnitTests()        : %s\n".
            "  conexión de base de datos : %s\n".
            "  base de datos             : %s\n",
            app()->environment(),
            var_export(config('app.env'), true),
            var_export(env('APP_ENV'), true),
            var_export($_ENV['APP_ENV'] ?? null, true),
            var_export($_SERVER['APP_ENV'] ?? null, true),
            var_export(getenv('APP_ENV'), true),
            app()->runningUnitTests() ? 'true' : 'false',
            config('database.default'),
            config('database.connections.'.config('database.default').'.database'),
        );

        // Si esto falla, el mensaje de arriba dice exactamente qué está mal.
        $this->assertTrue(
            app()->runningUnitTests(),
            'El entorno NO es "testing": CSRF queda activo y todo POST devuelve 419.'.$detalle
        );

        $conexion = config('database.default');
        $base = config('database.connections.'.$conexion.'.database');
        $this->assertTrue(
            ($conexion === 'sqlite' && $base === ':memory:')
                || ($conexion === 'pgsql' && $base === 'lkw_test'),
            'La suite exige SQLite :memory: o PostgreSQL lkw_test, nunca la base de desarrollo.'.$detalle
        );
    }
}
