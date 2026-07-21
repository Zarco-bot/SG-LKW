<?php

use Illuminate\Support\Str;

return [

    // En produccion se recomienda 'database' (tabla sessions incluida en las
    // migraciones) para poder invalidar sesiones y sobrevivir reinicios.
    'driver' => env('SESSION_DRIVER', 'database'),

    'lifetime' => (int) env('SESSION_LIFETIME', 60),
    'expire_on_close' => env('SESSION_EXPIRE_ON_CLOSE', false),

    // Cifrado de la carga de sesion en reposo.
    'encrypt' => env('SESSION_ENCRYPT', false),

    'files' => storage_path('framework/sessions'),
    'connection' => env('SESSION_CONNECTION'),
    'table' => env('SESSION_TABLE', 'sessions'),
    'store' => env('SESSION_STORE'),
    'lottery' => [2, 100],

    'cookie' => env(
        'SESSION_COOKIE',
        Str::slug(env('APP_NAME', 'lkw'), '_').'_session'
    ),

    'path' => env('SESSION_PATH', '/'),
    'domain' => env('SESSION_DOMAIN'),

    // Cookies seguras: Secure solo por HTTPS (produccion), siempre HttpOnly,
    // SameSite=lax por defecto (protege CSRF cross-site sin romper la navegacion).
    'secure' => env('SESSION_SECURE_COOKIE', false),
    'http_only' => env('SESSION_HTTP_ONLY', true),
    'same_site' => env('SESSION_SAME_SITE', 'lax'),
    'partitioned' => env('SESSION_PARTITIONED_COOKIE', false),
];
