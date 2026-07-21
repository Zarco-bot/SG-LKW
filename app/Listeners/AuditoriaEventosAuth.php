<?php

namespace App\Listeners;

use App\Models\Auditoria;
use App\Services\RegistroAuditoria;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Events\Dispatcher;

/**
 * Suscriptor de eventos de autenticacion -> bitacora de auditoria.
 * Registra inicios de sesion, intentos fallidos, bloqueo temporal y cierre.
 */
class AuditoriaEventosAuth
{
    public function onLogin(Login $event): void
    {
        $event->user->forceFill(['last_login_at' => now()])->saveQuietly();

        RegistroAuditoria::registrar(Auditoria::LOGIN, [
            'user' => $event->user,
            'descripcion' => 'Inicio de sesion exitoso.',
            'resultado' => 'ok',
        ]);
    }

    public function onFailed(Failed $event): void
    {
        RegistroAuditoria::registrar(Auditoria::LOGIN_FALLIDO, [
            'user' => $event->user,
            'email' => $event->credentials['email'] ?? null,
            'descripcion' => $event->user
                ? 'Contrasena incorrecta o cuenta desactivada.'
                : 'Correo no registrado.',
            'resultado' => 'fallo',
        ]);
    }

    public function onLockout(Lockout $event): void
    {
        RegistroAuditoria::registrar(Auditoria::BLOQUEO_TEMPORAL, [
            'email' => $event->request->input('email'),
            'descripcion' => 'Bloqueo temporal por intentos fallidos repetidos.',
            'resultado' => 'bloqueado',
        ]);
    }

    public function onLogout(Logout $event): void
    {
        if ($event->user) {
            RegistroAuditoria::registrar(Auditoria::LOGOUT, [
                'user' => $event->user,
                'descripcion' => 'Cierre de sesion.',
                'resultado' => 'ok',
            ]);
        }
    }

    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'onLogin',
            Failed::class => 'onFailed',
            Lockout::class => 'onLockout',
            Logout::class => 'onLogout',
        ];
    }
}
