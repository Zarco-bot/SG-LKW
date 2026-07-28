<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Salud sin estado
|--------------------------------------------------------------------------
|
| Estas rutas se cargan fuera del grupo "web": no abren sesión, no escriben
| cookies y no ejecutan autenticación. Están pensadas para balanceadores y
| monitores externos.
|
*/

Route::get('/health/ready', function () {
    try {
        DB::connection()->getPdo();

        return response()->json(['estado' => 'ok', 'bd' => 'ok'], 200);
    } catch (Throwable) {
        return response()->json(['estado' => 'degradado', 'bd' => 'sin_conexion'], 503);
    }
})->name('health.ready');

Route::get('/health/worker', function () {
    try {
        $ultimo = Cache::get('monitor:worker:last_seen');
    } catch (Throwable) {
        return response()->json([
            'estado' => 'degradado',
            'worker' => 'cache_sin_conexion',
        ], 503);
    }
    $maximo = max(30, (int) config('monitoring.worker_max_age_seconds', 180));
    if (! $ultimo) {
        return response()->json([
            'estado' => 'degradado',
            'worker' => 'sin_latido',
        ], 503);
    }

    try {
        $segundos = now()->diffInSeconds(Carbon::parse($ultimo), true);
    } catch (Throwable) {
        return response()->json([
            'estado' => 'degradado',
            'worker' => 'latido_invalido',
        ], 503);
    }

    $sano = $segundos <= $maximo;

    return response()->json([
        'estado' => $sano ? 'ok' : 'degradado',
        'worker' => $sano ? 'ok' : 'latido_vencido',
        'antiguedad_segundos' => (int) round($segundos),
    ], $sano ? 200 : 503);
})->name('health.worker');
