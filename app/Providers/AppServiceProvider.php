<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Paginacion con el estilo propio (sin depender de Tailwind/Bootstrap).
        Paginator::defaultView('vendor.pagination.lkw');
        Paginator::defaultSimpleView('vendor.pagination.lkw-simple');
    }
}
