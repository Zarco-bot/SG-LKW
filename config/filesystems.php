<?php

return [
    'default' => env('FILESYSTEM_DISK', 'local'),

    'disks' => [
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
        ],
        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'throw' => false,
        ],
        // Archivos a importar (privados). En produccion se puede apuntar la
        // importacion a S3 con IMPORTACION_DISCO=s3 (ver config/importacion.php)
        // sin tocar el codigo. NUNCA es publico.
        'importaciones' => [
            'driver' => 'local',
            'root' => storage_path('app/private/importaciones'),
            'throw' => false,
        ],
        // Almacenamiento de objetos compatible con S3 (fotos de fases futuras).
        // [PENDIENTE LKW] credenciales cloud reales.
        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
        ],
    ],

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],
];
