<?php

use App\Http\Controllers\Admin\AuditoriaController;
use App\Http\Controllers\Admin\RolController;
use App\Http\Controllers\Admin\SucursalController;
use App\Http\Controllers\Admin\UsuarioController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordCambioController;
use App\Http\Controllers\Auth\PasswordRecuperacionController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\SucursalSesionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Reglas generales
|--------------------------------------------------------------------------
| - Registro publico DESHABILITADO (no hay rutas de registro).
| - Autorizacion siempre en el servidor: los modulos llevan 'permiso:mod.accion'.
| - Flujo obligatorio: login -> sucursal.activa -> home. El middleware
|   'sucursal.activa' se aplica solo a las rutas operativas (home, admin).
| - /health (liveness) lo provee el framework (withRouting health: '/health').
| - /health/ready (readiness) comprueba ademas la conexion a la base de datos,
|   para que un balanceador solo envie trafico a instancias realmente listas.
*/

Route::get('/', fn () => auth()->check() ? redirect()->route('home') : redirect()->route('login'));

// Readiness: aplicacion + base de datos. Publico (sin sesion), para health checks.
Route::get('/health/ready', function () {
    try {
        \Illuminate\Support\Facades\DB::connection()->getPdo();

        return response()->json(['estado' => 'ok', 'bd' => 'ok'], 200);
    } catch (\Throwable $e) {
        return response()->json(['estado' => 'degradado', 'bd' => 'sin_conexion'], 503);
    }
})->name('health.ready');

// ==================== INVITADO (sin sesion) ====================
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'mostrar'])->name('login');
    Route::post('/login', [LoginController::class, 'ingresar']);

    Route::get('/password/recuperar', [PasswordRecuperacionController::class, 'solicitar'])->name('password.request');
    Route::post('/password/recuperar', [PasswordRecuperacionController::class, 'enviarEnlace'])->name('password.email');
    Route::get('/password/restablecer/{token}', [PasswordRecuperacionController::class, 'mostrarFormulario'])->name('password.reset');
    Route::post('/password/restablecer', [PasswordRecuperacionController::class, 'restablecer'])->name('password.store');
});

// ==================== AUTENTICADO ====================
Route::middleware('auth')->group(function () {

    Route::post('/logout', [LoginController::class, 'salir'])->name('logout');

    // Cambio obligatorio de contrasena (antes del selector de sucursal).
    Route::get('/password/cambio', [PasswordCambioController::class, 'mostrar'])->name('password.cambio');
    Route::put('/password/cambio', [PasswordCambioController::class, 'guardar'])->name('password.cambio.guardar');

    // Seleccion obligatoria de sucursal.
    Route::get('/sucursal', [SucursalSesionController::class, 'seleccionar'])->name('sucursal.seleccionar');
    Route::post('/sucursal', [SucursalSesionController::class, 'guardar'])->name('sucursal.guardar');

    // Perfil (accesible sin sucursal activa).
    Route::get('/perfil', [PerfilController::class, 'mostrar'])->name('perfil');
    Route::put('/perfil/password', [PerfilController::class, 'actualizarPassword'])->name('perfil.password');

    // ------- Requieren sucursal activa -------
    Route::middleware('sucursal.activa')->group(function () {

        Route::get('/home', [HomeController::class, 'index'])->name('home');

        Route::prefix('admin')->name('admin.')->group(function () {

            Route::middleware('permiso:usuarios.ver')->group(function () {
                Route::get('/usuarios', [UsuarioController::class, 'index'])->name('usuarios.index');
            });
            Route::middleware('permiso:usuarios.crear')->group(function () {
                Route::get('/usuarios/crear', [UsuarioController::class, 'create'])->name('usuarios.create');
                Route::post('/usuarios', [UsuarioController::class, 'store'])->name('usuarios.store');
            });
            Route::middleware('permiso:usuarios.editar')->group(function () {
                Route::get('/usuarios/{usuario}/editar', [UsuarioController::class, 'edit'])->name('usuarios.edit');
                Route::put('/usuarios/{usuario}', [UsuarioController::class, 'update'])->name('usuarios.update');
            });
            Route::middleware('permiso:usuarios.desactivar')->group(function () {
                Route::post('/usuarios/{usuario}/estado', [UsuarioController::class, 'toggleActivo'])->name('usuarios.toggle');
            });
            Route::middleware('permiso:usuarios.resetear_password')->group(function () {
                Route::post('/usuarios/{usuario}/reset', [UsuarioController::class, 'resetPassword'])->name('usuarios.reset');
            });

            Route::middleware('permiso:roles.ver')->group(function () {
                Route::get('/roles', [RolController::class, 'index'])->name('roles.index');
            });
            Route::middleware('permiso:roles.crear')->group(function () {
                Route::post('/roles', [RolController::class, 'store'])->name('roles.store');
            });
            Route::middleware('permiso:roles.editar')->group(function () {
                Route::get('/roles/{rol}/editar', [RolController::class, 'edit'])->name('roles.edit');
                Route::put('/roles/{rol}', [RolController::class, 'update'])->name('roles.update');
            });

            Route::middleware('permiso:sucursales.ver')->group(function () {
                Route::get('/sucursales', [SucursalController::class, 'index'])->name('sucursales.index');
            });
            Route::middleware('permiso:sucursales.editar')->group(function () {
                Route::put('/sucursales/{sucursal}', [SucursalController::class, 'update'])->name('sucursales.update');
            });

            Route::middleware('permiso:auditoria.ver')->group(function () {
                Route::get('/auditoria', [AuditoriaController::class, 'index'])->name('auditoria.index');
            });
        });
    });
});
