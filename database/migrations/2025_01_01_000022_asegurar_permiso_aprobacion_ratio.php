<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $ahora = now();
        DB::table('permisos')->insertOrIgnore([
            'slug' => 'ordenes_servicio.aprobar_excepcion_ratio',
            'modulo' => 'ordenes_servicio',
            'accion' => 'aprobar_excepcion_ratio',
            'nombre' => 'Ordenes de servicio - Aprobar excepción de indicador',
            'updated_at' => $ahora,
            'created_at' => $ahora,
        ]);
        DB::table('permisos')
            ->where('slug', 'ordenes_servicio.aprobar_excepcion_ratio')
            ->update([
                'modulo' => 'ordenes_servicio',
                'accion' => 'aprobar_excepcion_ratio',
                'nombre' => 'Ordenes de servicio - Aprobar excepción de indicador',
                'updated_at' => $ahora,
            ]);

        $permisoId = DB::table('permisos')
            ->where('slug', 'ordenes_servicio.aprobar_excepcion_ratio')
            ->value('id');
        if (! $permisoId) {
            return;
        }

        $gerenteId = DB::table('roles')->where('slug', 'gerente_general')->value('id');
        if ($gerenteId) {
            DB::table('permiso_rol')->insertOrIgnore([
                'rol_id' => $gerenteId,
                'permiso_id' => $permisoId,
            ]);
        }

        $jefeId = DB::table('roles')->where('slug', 'jefe_taller')->value('id');
        if ($jefeId) {
            DB::table('permiso_rol')
                ->where('rol_id', $jefeId)
                ->where('permiso_id', $permisoId)
                ->delete();
        }
    }

    public function down(): void
    {
        // No se elimina el permiso ni su historia durante un rollback. Quitar
        // una facultad de producción requiere una decisión explícita.
    }
};
