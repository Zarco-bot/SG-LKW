<?php

/**
 * Configuracion propia del dominio LKW (Fase 0).
 * Centraliza reglas de negocio configurables por entorno para no dispersar
 * numeros magicos por el codigo.
 */
return [

    // Bloqueo temporal tras intentos fallidos de inicio de sesion.
    'auth' => [
        'max_intentos' => (int) env('AUTH_MAX_INTENTOS', 5),
        'bloqueo_minutos' => (int) env('AUTH_BLOQUEO_MINUTOS', 15),
    ],

    // Politica minima de contrasenas (se valida ademas en el servidor).
    'password' => [
        'min' => 10,
        'mayusculas' => true,
        'numeros' => true,
    ],

    // Cuenta inicial de administracion (solo la usa el seeder).
    'seed_admin' => [
        'name' => env('SEED_ADMIN_NAME', 'Administracion LKW'),
        'email' => env('SEED_ADMIN_EMAIL', 'admin@lkw.local'),
        'password' => env('SEED_ADMIN_PASSWORD'),
    ],
];
