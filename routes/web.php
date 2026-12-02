<?php

use App\Http\Controllers\Admin\AuditoriaController;
use App\Http\Controllers\Admin\ParametroProformaController;
use App\Http\Controllers\Admin\RolController;
use App\Http\Controllers\Admin\SucursalController;
use App\Http\Controllers\Admin\UsuarioController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordCambioController;
use App\Http\Controllers\Auth\PasswordRecuperacionController;
use App\Http\Controllers\ClientesBusquedaController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\OrdenServicioAprobacionRatioController;
use App\Http\Controllers\OrdenServicioController;
use App\Http\Controllers\OrdenServicioDocumentoController;
use App\Http\Controllers\OrdenServicioEstadoController;
use App\Http\Controllers\OsEvidenciaController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\PermisoSolicitudController;
use App\Http\Controllers\ProformaController;
use App\Http\Controllers\ProformaItemDesbloqueoController;
use App\Http\Controllers\RegistroUtDiarioController;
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
| - /health/ready y /health/worker se cargan sin sesión desde routes/health.php.
*/

Route::get('/', fn () => auth()->check() ? redirect()->route('home') : redirect()->route('login'));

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

        // Solicitudes de permisos especiales para operaciones sensibles.
        Route::get('/mis-solicitudes-permisos', [PermisoSolicitudController::class, 'create'])
            ->name('permisos.solicitudes.create');
        Route::post('/mis-solicitudes-permisos', [PermisoSolicitudController::class, 'store'])
            ->name('permisos.solicitudes.store');

        Route::middleware('permiso:proformas.crear|proformas.editar')->group(function () {
            Route::get('/clientes/buscar', [ClientesBusquedaController::class, 'index'])
                ->name('clientes.buscar');
            Route::get('/clientes/{cliente}/vehiculos', [ClientesBusquedaController::class, 'vehiculos'])
                ->whereNumber('cliente')->name('clientes.vehiculos');
        });

        // Flujo operativo de la Fase 1: proforma inicial, aceptación,
        // expediente/OS y ampliaciones acumulativas durante el mantenimiento.
        Route::middleware('permiso:proformas.ver')->group(function () {
            Route::get('/proformas', [ProformaController::class, 'index'])->name('proformas.index');
            Route::get('/proformas/{proforma}', [ProformaController::class, 'show'])
                ->whereNumber('proforma')->name('proformas.show');
        });
        Route::middleware('permiso:proformas.crear')->group(function () {
            Route::get('/proformas/crear/nueva', [ProformaController::class, 'create'])
                ->middleware('permiso:ordenes_servicio.crear')->name('proformas.create');
            Route::post('/proformas', [ProformaController::class, 'store'])
                ->middleware('permiso:ordenes_servicio.crear')->name('proformas.store');
            Route::post(
                '/ordenes-servicio/{ordenServicio}/proformas/ampliacion',
                [ProformaController::class, 'crearAmpliacion']
            )
                ->whereNumber('ordenServicio')
                ->middleware('permiso:ordenes_servicio.ver')
                ->name('proformas.ampliacion.crear');
        });
        Route::middleware('permiso:proformas.editar')->group(function () {
            Route::get('/proformas/{proforma}/editar', [ProformaController::class, 'edit'])
                ->whereNumber('proforma')->name('proformas.edit');
            Route::put('/proformas/{proforma}', [ProformaController::class, 'update'])
                ->whereNumber('proforma')->name('proformas.update');
        });
        // Desbloqueo de un trabajo ya aprobado: el taller lo solicita con su
        // permiso de edición; autorizarlo exige un permiso que no tiene.
        Route::post(
            '/proformas/{proforma}/desbloqueos',
            [ProformaItemDesbloqueoController::class, 'solicitar']
        )
            ->whereNumber('proforma')
            ->middleware('permiso:proformas.editar')
            ->name('proformas.desbloqueos.solicitar');
        Route::post(
            '/proformas/{proforma}/desbloqueos/{desbloqueo}/resolver',
            [ProformaItemDesbloqueoController::class, 'resolver']
        )
            ->whereNumber('proforma')
            ->whereNumber('desbloqueo')
            ->middleware('permiso:proformas.desbloquear_aprobado')
            ->name('proformas.desbloqueos.resolver');

        Route::post('/proformas/{proforma}/aceptar', [ProformaController::class, 'aceptar'])
            ->whereNumber('proforma')->middleware('permiso:proformas.aceptar')->name('proformas.aceptar');
        Route::post('/proformas/{proforma}/rechazar', [ProformaController::class, 'rechazar'])
            ->whereNumber('proforma')->middleware('permiso:proformas.aceptar')->name('proformas.rechazar');
        Route::post('/proformas/{proforma}/anular', [ProformaController::class, 'anular'])
            ->whereNumber('proforma')->middleware('permiso:proformas.anular')->name('proformas.anular');
        Route::delete('/proformas/{proforma}', [ProformaController::class, 'destroy'])
            ->whereNumber('proforma')->middleware('permiso:proformas.eliminar')->name('proformas.destroy');
        Route::get('/proformas/prueba', fn () => redirect()->route('proformas.create'))
            ->name('proformas.prueba');

        Route::middleware(['permiso:ordenes_servicio.crear', 'permiso:proformas.crear'])->group(function () {
            Route::get('/ordenes-servicio/crear/nueva', [OrdenServicioController::class, 'create'])
                ->name('ordenes-servicio.create');
            Route::post('/ordenes-servicio', [OrdenServicioController::class, 'store'])
                ->name('ordenes-servicio.store');
        });

        Route::middleware('permiso:ordenes_servicio.ver')->group(function () {
            Route::get('/ordenes-servicio/{ordenServicio}/uts', [RegistroUtDiarioController::class, 'index'])
                ->whereNumber('ordenServicio')->name('ordenes-servicio.uts.index');
            Route::get('/ordenes-servicio', [OrdenServicioController::class, 'index'])
                ->name('ordenes-servicio.index');
            Route::get(
                '/ordenes-servicio/{ordenServicio}/documentos/{cierre}',
                [OrdenServicioDocumentoController::class, 'show']
            )
                ->whereNumber('ordenServicio')
                ->whereNumber('cierre')
                ->name('ordenes-servicio.documentos.show');
            Route::get(
                '/ordenes-servicio/{ordenServicio}/documentos/{cierre}/fotos/{indice}',
                [OrdenServicioDocumentoController::class, 'foto']
            )
                ->whereNumber('ordenServicio')
                ->whereNumber('cierre')
                ->whereNumber('indice')
                ->name('ordenes-servicio.documentos.foto');
            // Las fotografias del estado del vehiculo son datos del cliente: el
            // disco es privado y el archivo se entrega solo tras comprobar
            // sesion, permiso de lectura y sucursal activa.
            Route::get(
                '/ordenes-servicio/{ordenServicio}/evidencias/{evidencia}',
                [OsEvidenciaController::class, 'ver']
            )
                ->whereNumber('ordenServicio')
                ->whereNumber('evidencia')
                ->name('ordenes-servicio.evidencias.ver');
            // La hoja pide esta: pesa unos pocos kilobytes en vez de megabytes.
            Route::get(
                '/ordenes-servicio/{ordenServicio}/evidencias/{evidencia}/miniatura',
                [OsEvidenciaController::class, 'miniatura']
            )
                ->whereNumber('ordenServicio')
                ->whereNumber('evidencia')
                ->name('ordenes-servicio.evidencias.miniatura');
            Route::get('/ordenes-servicio/{ordenServicio}', [OrdenServicioController::class, 'show'])
                ->whereNumber('ordenServicio')
                ->name('ordenes-servicio.show');
        });
        Route::middleware('permiso:ordenes_servicio.editar')->group(function () {
            Route::get(
                '/ordenes-servicio/{ordenServicio}/editar',
                [OrdenServicioController::class, 'edit']
            )
                ->whereNumber('ordenServicio')
                ->name('ordenes-servicio.edit');
            Route::put(
                '/ordenes-servicio/{ordenServicio}',
                [OrdenServicioController::class, 'update']
            )
                ->whereNumber('ordenServicio')
                ->name('ordenes-servicio.update');
            Route::post(
                '/ordenes-servicio/{ordenServicio}/iniciar-mantenimiento',
                [OrdenServicioEstadoController::class, 'iniciarMantenimiento']
            )
                ->whereNumber('ordenServicio')
                ->name('ordenes-servicio.iniciar-mantenimiento');
        });
        Route::middleware('permiso:ordenes_servicio.registrar_ut')->group(function () {
            Route::post('/ordenes-servicio/{ordenServicio}/uts', [RegistroUtDiarioController::class, 'store'])
                ->whereNumber('ordenServicio')->name('ordenes-servicio.uts.store');
            Route::put('/ordenes-servicio/{ordenServicio}/uts/{registroUtDiario}', [RegistroUtDiarioController::class, 'update'])
                ->whereNumber('ordenServicio')->whereNumber('registroUtDiario')->name('ordenes-servicio.uts.update');
            Route::delete('/ordenes-servicio/{ordenServicio}/uts/{registroUtDiario}', [RegistroUtDiarioController::class, 'destroy'])
                ->whereNumber('ordenServicio')->whereNumber('registroUtDiario')->name('ordenes-servicio.uts.destroy');
        });
        Route::middleware('permiso:ordenes_servicio.cerrar')->group(function () {
            Route::post(
                '/ordenes-servicio/{ordenServicio}/preparar-cierre',
                [OrdenServicioEstadoController::class, 'prepararCierre']
            )
                ->whereNumber('ordenServicio')
                ->name('ordenes-servicio.preparar-cierre');
            Route::post(
                '/ordenes-servicio/{ordenServicio}/solicitar-excepcion-ratio',
                [OrdenServicioAprobacionRatioController::class, 'solicitar']
            )
                ->whereNumber('ordenServicio')
                ->name('ordenes-servicio.excepcion-ratio.solicitar');
            Route::post(
                '/ordenes-servicio/{ordenServicio}/cerrar',
                [OrdenServicioEstadoController::class, 'cerrar']
            )
                ->whereNumber('ordenServicio')
                ->name('ordenes-servicio.cerrar');
        });
        Route::post(
            '/ordenes-servicio/{ordenServicio}/excepciones/{aprobacion}/resolver',
            [OrdenServicioAprobacionRatioController::class, 'resolver']
        )
            ->whereNumber('ordenServicio')
            ->whereNumber('aprobacion')
            ->middleware('permiso:ordenes_servicio.aprobar_excepcion_ratio')
            ->name('ordenes-servicio.excepcion-ratio.resolver');
        Route::post(
            '/ordenes-servicio/{ordenServicio}/volver-mantenimiento',
            [OrdenServicioEstadoController::class, 'volverMantenimiento']
        )
            ->whereNumber('ordenServicio')
            ->middleware('permiso:ordenes_servicio.reabrir')
            ->name('ordenes-servicio.volver-mantenimiento');
        Route::post(
            '/ordenes-servicio/{ordenServicio}/anular',
            [OrdenServicioEstadoController::class, 'anular']
        )
            ->whereNumber('ordenServicio')
            ->middleware('permiso:ordenes_servicio.anular')
            ->name('ordenes-servicio.anular');
        Route::post(
            '/proformas/{proforma}/orden-servicio',
            [OrdenServicioController::class, 'storeDesdeProforma']
        )
            ->whereNumber('proforma')
            ->middleware('permiso:ordenes_servicio.crear')
            ->name('ordenes-servicio.desde-proforma');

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
                Route::get('/solicitudes-permisos', [PermisoSolicitudController::class, 'adminIndex'])
                    ->name('solicitudes-permisos.index');
                Route::post('/solicitudes-permisos/{solicitud}/resolver', [PermisoSolicitudController::class, 'resolver'])
                    ->whereNumber('solicitud')->name('solicitudes-permisos.resolver');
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

            Route::middleware('permiso:parametros_proforma.ver')->group(function () {
                Route::get('/parametros-proforma', [ParametroProformaController::class, 'index'])
                    ->name('parametros-proforma.index');
            });
            Route::middleware('permiso:parametros_proforma.editar')->group(function () {
                Route::put('/parametros-proforma', [ParametroProformaController::class, 'update'])
                    ->name('parametros-proforma.update');
            });
        });
    });
});
