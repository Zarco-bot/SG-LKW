<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Variables que la configuración de pruebas debe imponer siempre.
     *
     * Laravel resuelve las variables leyendo $_SERVER antes que $_ENV. PHPUnit,
     * incluso con force="true", solo escribe $_ENV y putenv(); Docker Compose sí
     * escribe $_SERVER. Sin esta sincronización ganaba el entorno del contenedor
     * y la suite corría como "local" contra la base de desarrollo.
     */
    private const VARIABLES_DE_PRUEBA = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'sqlite',
        'DB_DATABASE' => ':memory:',
    ];

    public function createApplication()
    {
        $this->imponerEntornoDePruebas();

        $app = require __DIR__.'/../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        $this->exigirBaseDeDatosSegura($app);

        return $app;
    }

    /**
     * Se ejecuta ANTES de arrancar la aplicación: si phpunit.xml declaró un
     * valor de pruebas, se copia también a $_SERVER, que es lo que Laravel mira
     * primero. Si no lo declaró, se aplica el valor seguro por omisión.
     */
    private function imponerEntornoDePruebas(): void
    {
        foreach (self::VARIABLES_DE_PRUEBA as $clave => $porOmision) {
            $valor = $_ENV[$clave] ?? (getenv($clave) ?: null) ?? $porOmision;

            if (($clave === 'APP_ENV' && $valor !== 'testing')) {
                $valor = 'testing';
            }

            $_SERVER[$clave] = $valor;
            $_ENV[$clave] = $valor;
            putenv("{$clave}={$valor}");
        }
    }

    /**
     * Esta comprobación ya no depende del entorno.
     *
     * Antes vivía dentro de un if ($app->environment('testing')): cuando el
     * entorno se colaba como "local" la protección no llegaba a ejecutarse, que
     * es justo el caso en el que hacía falta.
     */
    private function exigirBaseDeDatosSegura($app): void
    {
        $conexion = (string) $app['config']->get('database.default');
        $base = (string) $app['config']->get("database.connections.{$conexion}.database");

        $sqliteSeguro = $conexion === 'sqlite'
            && ($base === ':memory:' || str_contains(strtolower($base), 'test'));
        $baseNombradaSegura = $conexion !== 'sqlite'
            && str_contains(strtolower($base), 'test');

        if ($sqliteSeguro || $baseNombradaSegura) {
            return;
        }

        throw new \RuntimeException(
            'PRUEBAS ABORTADAS: la conexión apunta a una base no segura '
            ."({$conexion}:{$base}). Las pruebas borran y remigran la base, así "
            .'que solo pueden correr sobre SQLite :memory: o una base con "test" '
            .'en el nombre. Entorno detectado: '.$app->environment().'.'
        );
    }
}
