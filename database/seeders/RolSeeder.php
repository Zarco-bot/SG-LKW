<?php

namespace Database\Seeders;

use App\Models\Permiso;
use App\Models\Rol;
use Illuminate\Database\Seeder;

/**
 * Perfiles iniciales (los 12 actores de LKW). Los permisos aqui son una
 * PROPUESTA provisional, editable desde Administracion > Roles y permisos;
 * la lista de roles puede ampliarse sin reprogramar.
 *
 * El Gerente General y el Jefe de Taller reciben los permisos del recorrido de
 * proformas y OS. Los demas perfiles permanecen en consulta hasta que LKW
 * confirme los usuarios reales de cada fase.
 */
class RolSeeder extends Seeder
{
    /** slug => [nombre, alcance, es_sistema, activo, permisos] ('TODOS'|'modulo.*'|slug) */
    public const PERFILES = [
        'superadmin' => ['Superadministrador',              'nacional', true,  true,  ['TODOS']],
        'gerente_general' => ['Gerente General',                 'nacional', false, true,  ['panel.ver', 'usuarios.ver', 'roles.ver', 'sucursales.ver', 'auditoria.ver', 'proformas.*', 'ordenes_servicio.*', 'parametros_proforma.*']],
        'gerente_servicios' => ['Gerente de Servicios',            'nacional', false, true,  ['panel.ver', 'usuarios.ver', 'proformas.ver', 'proformas.anular', 'ordenes_servicio.ver', 'ordenes_servicio.anular']],
        'jefe_administrativo' => ['Jefe Administrativo Nacional',    'nacional', false, true,  ['panel.ver', 'usuarios.*', 'sucursales.ver', 'auditoria.ver']],
        'jefe_taller' => ['Jefe de Taller',                  'sucursal', false, true,  [
            'panel.ver',
            'proformas.*',
            'ordenes_servicio.ver',
            'ordenes_servicio.crear',
            'ordenes_servicio.editar',
            'ordenes_servicio.cerrar',
            'ordenes_servicio.reabrir',
            'ordenes_servicio.registrar_ut',
        ]],
        'tecnico' => ['Tecnico',                         'sucursal', false, true,  ['panel.ver']],
        'asistente_comercial' => ['Asistente Administrativa Comercial', 'sucursal', false, true, ['panel.ver']],
        'ventas_repuestos' => ['Ejecutivo de Ventas de Repuestos', 'sucursal', false, true, ['panel.ver']],
        'almacen' => ['Personal de Almacen',             'sucursal', false, true,  ['panel.ver']],
        'rrhh' => ['Recursos Humanos',                'nacional', false, true,  ['panel.ver', 'usuarios.ver']],
        'marketing' => ['Marketing',                       'nacional', false, true,  ['panel.ver']],
        'consulta' => ['Usuario de consulta',             'sucursal', false, true,  ['panel.ver']],
        // Cliente futuro: rol inactivo, sin acceso todavia.
        'cliente' => ['Cliente (futuro)',                'sucursal', false, false, []],
    ];

    public function run(): void
    {
        $todos = Permiso::pluck('id', 'slug');

        foreach (self::PERFILES as $slug => [$nombre, $alcance, $esSistema, $activo, $permisos]) {
            $rol = Rol::withTrashed()->updateOrCreate(
                ['slug' => $slug],
                [
                    'nombre' => $nombre,
                    'alcance' => $alcance,
                    'es_sistema' => $esSistema,
                    'activo' => $activo,
                    'deleted_at' => null,
                ]
            );

            // sync solo si el rol no tiene permisos personalizados (respeta
            // ajustes hechos luego desde la pantalla de administracion).
            if ($rol->wasRecentlyCreated || $rol->permisos()->count() === 0) {
                $rol->permisos()->sync($this->resolver($permisos, $todos));
            }
        }

        // Agrega de forma idempotente los permisos del nuevo módulo incluso
        // cuando el rol ya tenía personalizaciones de la Fase 0. No se quita
        // ningún permiso configurado por LKW.
        $asignacionesFase1 = [
            'gerente_general' => ['proformas.*', 'ordenes_servicio.*', 'parametros_proforma.*'],
            'gerente_servicios' => ['proformas.ver', 'proformas.anular', 'ordenes_servicio.ver', 'ordenes_servicio.anular'],
            'jefe_taller' => [
                'proformas.*',
                'ordenes_servicio.ver',
                'ordenes_servicio.crear',
                'ordenes_servicio.editar',
                'ordenes_servicio.cerrar',
                'ordenes_servicio.reabrir',
                'ordenes_servicio.registrar_ut',
            ],
        ];
        foreach ($asignacionesFase1 as $rolSlug => $permisos) {
            Rol::where('slug', $rolSlug)->first()?->permisos()
                ->syncWithoutDetaching($this->resolver($permisos, $todos));
        }

        $permisoAnularOs = $todos['ordenes_servicio.anular'] ?? null;
        if ($permisoAnularOs) {
            Rol::where('slug', 'jefe_taller')->first()?->permisos()->detach($permisoAnularOs);
        }

        // Separación de funciones: el jefe de taller puede solicitar una
        // excepción, pero nunca aprobar su propia decisión no rentable.
        $permisoExcepcion = $todos['ordenes_servicio.aprobar_excepcion_ratio'] ?? null;
        if ($permisoExcepcion) {
            Rol::where('slug', 'jefe_taller')->first()?->permisos()
                ->detach($permisoExcepcion);
        }

        // Misma regla para desbloquear un trabajo ya aprobado por el cliente:
        // el taller lo solicita, la gerencia lo autoriza.
        $permisoDesbloqueo = $todos['proformas.desbloquear_aprobado'] ?? null;
        if ($permisoDesbloqueo) {
            Rol::where('slug', 'jefe_taller')->first()?->permisos()
                ->detach($permisoDesbloqueo);
            Rol::where('slug', 'gerente_general')->first()?->permisos()
                ->syncWithoutDetaching([$permisoDesbloqueo]);
        }
    }

    protected function resolver(array $definicion, $todos): array
    {
        $ids = [];
        foreach ($definicion as $item) {
            if ($item === 'TODOS') {
                return $todos->values()->all();
            }
            if (str_ends_with($item, '.*')) {
                $modulo = substr($item, 0, -2);
                foreach ($todos as $slug => $id) {
                    if (str_starts_with($slug, $modulo.'.')) {
                        $ids[] = $id;
                    }
                }

                continue;
            }
            if (isset($todos[$item])) {
                $ids[] = $todos[$item];
            }
        }

        return array_values(array_unique($ids));
    }
}
