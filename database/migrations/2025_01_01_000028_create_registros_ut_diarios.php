<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registros_ut_diarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_servicio_id')->constrained('ordenes_servicio')->cascadeOnDelete();
            $table->date('fecha');
            $table->string('tecnico_nombre', 180);
            $table->decimal('ut', 12, 2);
            $table->string('observacion', 1000)->nullable();
            $table->foreignId('creado_por')->constrained('users')->restrictOnDelete();
            $table->foreignId('actualizado_por')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['orden_servicio_id', 'fecha']);
        });

        $ahora = now();
        DB::table('permisos')->insertOrIgnore([
            'slug' => 'ordenes_servicio.registrar_ut', 'modulo' => 'ordenes_servicio',
            'accion' => 'registrar_ut', 'nombre' => 'Ordenes de servicio - Registrar UT diarias',
            'created_at' => $ahora, 'updated_at' => $ahora,
        ]);
        $permisoId = DB::table('permisos')->where('slug', 'ordenes_servicio.registrar_ut')->value('id');
        foreach (DB::table('roles')->whereIn('slug', ['gerente_general', 'jefe_taller'])->pluck('id') as $rolId) {
            DB::table('permiso_rol')->insertOrIgnore(['rol_id' => $rolId, 'permiso_id' => $permisoId, 'created_at' => $ahora, 'updated_at' => $ahora]);
        }

        $permisosAnulacion = DB::table('permisos')->whereIn('slug', [
            'proformas.ver', 'proformas.anular', 'ordenes_servicio.ver', 'ordenes_servicio.anular',
        ])->pluck('id');
        $gerenciaServicios = DB::table('roles')->where('slug', 'gerente_servicios')->value('id');
        if ($gerenciaServicios) {
            foreach ($permisosAnulacion as $id) {
                DB::table('permiso_rol')->insertOrIgnore(['rol_id' => $gerenciaServicios, 'permiso_id' => $id, 'created_at' => $ahora, 'updated_at' => $ahora]);
            }
        }
        $jefe = DB::table('roles')->where('slug', 'jefe_taller')->value('id');
        if ($jefe) {
            DB::table('permiso_rol')->where('rol_id', $jefe)->where('permiso_id', DB::table('permisos')->where('slug', 'ordenes_servicio.anular')->value('id'))->delete();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('registros_ut_diarios');
    }
};
