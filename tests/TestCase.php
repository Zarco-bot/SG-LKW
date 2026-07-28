<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = require __DIR__.'/../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        if ($app->environment('testing')) {
            $conexion = (string) $app['config']->get('database.default');
            $base = (string) $app['config']->get("database.connections.{$conexion}.database");
            $sqliteSeguro = $conexion === 'sqlite'
                && ($base === ':memory:' || str_contains(strtolower($base), 'test'));
            $baseNombradaSegura = $conexion !== 'sqlite'
                && str_contains(strtolower($base), 'test');

            if (! $sqliteSeguro && ! $baseNombradaSegura) {
                throw new \RuntimeException(
                    'PRUEBAS ABORTADAS: la conexión apunta a una base no segura '
                    ."({$conexion}:{$base}). Usa SQLite :memory: o una base con "
                    .'"test" en el nombre.'
                );
            }
        }

        return $app;
    }
}
