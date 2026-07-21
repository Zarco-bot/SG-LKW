<?php

namespace Database\Seeders;

use App\Models\Permiso;
use Illuminate\Database\Seeder;

/**
 * Catalogo de permisos de la FASE 0. Solo cubre los modulos que EXISTEN en
 * esta fase (panel base y administracion). Los modulos de fases posteriores
 * (taller, proformas, almacen, caja, RRHH operativo, reportes...) agregaran
 * sus permisos cuando se construyan; el modelo no requiere reprogramar.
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
        'otorgar_nacional' => 'Otorgar alcance nacional',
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
