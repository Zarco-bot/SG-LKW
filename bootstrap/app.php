<?php

use App\Http\Middleware\RequiereSucursalActiva;
use App\Http\Middleware\VerificarEstadoCuenta;
use App\Http\Middleware\VerificarPermiso;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        // Endpoint de salud integrado del framework (0.3): responde en /health
        health: '/health',
        then: function () {
            require base_path('routes/health.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $proxies = env('TRUSTED_PROXIES');
        if ($proxies) {
            $middleware->trustProxies(
                at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)),
                headers: Request::HEADER_X_FORWARDED_FOR
                    | Request::HEADER_X_FORWARDED_HOST
                    | Request::HEADER_X_FORWARDED_PORT
                    | Request::HEADER_X_FORWARDED_PROTO
                    | Request::HEADER_X_FORWARDED_PREFIX
            );
        }

        // Alias de middleware usados por las rutas.
        $middleware->alias([
            'permiso' => VerificarPermiso::class,
            'sucursal.activa' => RequiereSucursalActiva::class,
        ]);

        // Redirecciones: invitados al login; usuarios ya autenticados que
        // entran a una ruta de invitado van a su panel.
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('home'));

        // En cada peticion web autenticada: si la cuenta fue desactivada, se
        // cierra la sesion de inmediato; si debe cambiar la contrasena, se le
        // obliga antes de continuar.
        $middleware->web(append: [
            VerificarEstadoCuenta::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Las vistas de error (403/404/419/429/500) viven en
        // resources/views/errors y no exponen informacion interna.
    })->create();
