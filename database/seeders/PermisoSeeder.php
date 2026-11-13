<?php

namespace Database\Seeders;

use App\Models\Permiso;
use Illuminate\Database\Seeder;

/**
 * Catálogo de permisos de la plataforma y del primer recorrido funcional de
 * proformas de la Fase 1.
 */
class PermisoSeeder extends Seeder
{
    /** modulo => [nombre_modulo, [acciones]] */
    public const CATALOGO = [
        'panel' => ['Panel principal',           ['ver']],
        'usuarios' => ['Administracion de usuarios', ['ver', 'crear', 'editar', 'desactivar', 'resetear_password']],
        'roles' => ['Roles y permisos',           ['ver', 'crear', 'editar']],
        'sucursales' => ['Sucursales',                 ['ver', 'editar']],
        'auditoria' => ['Bitacora de auditoria',      ['ver']],
        'proformas' => ['Proformas de servicio',       ['ver', 'crear', 'editar', 'aceptar', 'anular', 'eliminar', 'desbloquear_aprobado']],
        'ordenes_servicio' => ['Ordenes de servicio', ['ver', 'crear', 'editar', 'cerrar', 'reabrir', 'anular', 'aprobar_excepcion_ratio', 'registrar_ut']],
        'parametros_proforma' => ['Parametros globales de proforma', ['ver', 'editar']],
        // Privilegios especiales que NO se otorgan con el comodin usuarios.*:
        // otorgar_nacional permite conceder alcance nacional a otros usuarios.
        // Por defecto solo lo tiene el superadministrador; LKW puede concederlo
        // expresamente a otro rol desde la pantalla de roles.
        'privilegios' => ['Privilegios especiales',    ['otorgar_nacional']],
    ];

    public const ETIQUETAS_ACCION = [
        'ver' => 'Consultar',
        'crear' => 'Crear',
        'editar' => 'Modificar',
        'desactivar' => 'Activar/Desactivar',
        'resetear_password' => 'Restablecer contrasena',
        'aceptar' => 'Registrar aceptación',
        'anular' => 'Anular',
        'eliminar' => 'Eliminar borradores',
        'cerrar' => 'Cerrar',
        'reabrir' => 'Reabrir',
        'aprobar_excepcion_ratio' => 'Aprobar excepción de indicador',
        'desbloquear_aprobado' => 'Autorizar cambio de un trabajo aprobado',
        'otorgar_nacional' => 'Otorgar alcance nacional',
        'registrar_ut' => 'Registrar UT diarias por técnico',
    ];

    public function run(): void
    {
        foreach (self::CATALOGO as $modulo => [$nombreModulo, $acciones]) {
            foreach ($acciones as $accion) {
                Permiso::updateOrCreate(
                    ['slug' => "{$modulo}.{$accion}"],
                    [
                        'modulo' => $modulo,
                        'accion' => $accion,
                        'nombre' => $nombreModulo.' - '.(self::ETIQUETAS_ACCION[$accion] ?? ucfirst($accion)),
                    ]
                );
            }
        }
    }
}
