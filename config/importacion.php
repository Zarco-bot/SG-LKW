<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Importadores por tipo
    |--------------------------------------------------------------------------
    | Mapea un 'tipo' de lote a la clase que implementa ImportadorLote.
    | En la Fase 0 esta vacio a proposito: el motor esta listo, pero los
    | importadores concretos llegaran con cada modulo (clientes, vehiculos,
    | repuestos...) y con el archivo definitivo que entregue LKW.
    |
    |   'clientes' => \App\Support\Importacion\Importadores\ClientesImportador::class,
    */
    'importadores' => [
        // (se completara en fases posteriores)
    ],

    // Filas por bloque al procesar en segundo plano (evita cargar todo en memoria).
    'tamano_lote' => (int) env('IMPORTACION_TAMANO_LOTE', 500),

    // Disco de Storage donde se guardan los archivos a importar. En desarrollo
    // es un disco LOCAL PRIVADO ('importaciones'); en produccion se apunta a S3
    // con IMPORTACION_DISCO=s3, sin cambiar el codigo (usa siempre Storage::disk).
    'disco' => env('IMPORTACION_DISCO', 'importaciones'),
];
