<?php

namespace App\Services;

use App\Models\Auditoria;
use Illuminate\Support\Facades\Log;

/**
 * Punto unico para escribir en la bitacora de auditoria.
 *
 *   RegistroAuditoria::registrar(Auditoria::LOGIN, ['user' => $user]);
 *
 * Nunca lanza excepciones hacia el flujo principal: si la bitacora fallara,
 * se registra en el log de errores pero la operacion del usuario continua.
 */
class RegistroAuditoria
{
    public static function registrar(string $accion, array $datos = []): void
    {
        try {
            $request = request();
            $user = $datos['user'] ?? auth()->user();

            Auditoria::create([
                'user_id' => $user?->id,
                'email' => $datos['email'] ?? $user?->email,
                'accion' => $accion,
                'modulo' => $datos['modulo'] ?? null,
                'descripcion' => isset($datos['descripcion']) ? mb_substr($datos['descripcion'], 0, 500) : null,
                'resultado' => $datos['resultado'] ?? 'ok',
                'ip' => $request?->ip(),
                'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
                'sucursal_id' => $datos['sucursal_id'] ?? session('sucursal_activa_id') ?? $user?->sucursal_id,
                'datos_antes' => $datos['datos_antes'] ?? null,
                'datos_despues' => $datos['datos_despues'] ?? null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('No se pudo escribir en la bitacora de auditoria: '.$e->getMessage(), [
                'accion' => $accion,
            ]);
        }
    }
}
