<?php

namespace App\Providers;

use App\Listeners\AuditoriaEventosAuth;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Gate dinamico: cualquier habilidad con formato "modulo.accion" se
        // resuelve contra los permisos del rol del usuario. Permite usar en
        // todo el sistema @can('usuarios.crear'), $this->authorize(...) y
        // $user->can('...'). El superadmin pasa todas las verificaciones.
        Gate::before(function (User $user, string $ability) {
            if (! str_contains($ability, '.')) {
                return null;
            }

            return $user->tienePermiso($ability) ? true : null;
        });

        // Eventos de autenticacion -> bitacora de auditoria.
        Event::subscribe(AuditoriaEventosAuth::class);
    }
}
