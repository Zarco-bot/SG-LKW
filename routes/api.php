<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 (preparada para integraciones futuras)
|--------------------------------------------------------------------------
| Se versiona desde el inicio (/api/v1) como condicion para las integraciones
| de fases posteriores, SIN convertir la aplicacion web en una SPA. La app web
| usa sesiones + CSRF; esta API queda lista para autenticacion por token
| cuando LKW conecte lectores/dispositivos (Fase futura). En la Fase 0 solo
| expone un ping de version, sin datos de negocio.
*/

Route::prefix('v1')->group(function () {
    Route::get('/ping', fn () => response()->json([
        'servicio' => 'Sistema de Gestion LKW',
        'version'  => 'v1',
        'fase'     => 0,
        'hora'     => now()->toIso8601String(),
    ]));
});
