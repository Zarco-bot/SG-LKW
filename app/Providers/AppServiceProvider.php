<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Render termina TLS antes de PHP; fuerza enlaces seguros en producción.
        if (app()->environment('production') && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Paginacion con el estilo propio (sin depender de Tailwind/Bootstrap).
        Paginator::defaultView('vendor.pagination.lkw');
        Paginator::defaultSimpleView('vendor.pagination.lkw-simple');
    }
}
