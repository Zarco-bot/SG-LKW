<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Desbloqueo de un trabajo ya aprobado por el cliente.
 *
 * Un ítem heredado no puede modificarse: forma parte de un acuerdo firmado.
 * Cuando el taller necesita cambiarlo, pide autorización y otra persona
 * —nunca quien lo pide— la concede. Mismo patrón que la excepción de ratio.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proforma_item_desbloqueos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proforma_id')
                ->constrained('proformas')
                ->cascadeOnDelete();
            $table->foreignId('proforma_item_id')
                ->constrained('proforma_items')
                ->cascadeOnDelete();
            $table->foreignId('solicitada_por')->constrained('users')->restrictOnDelete();
            $table->text('motivo');
            $table->string('estado', 20)->default('pendiente');
            $table->foreignId('resuelta_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resuelta_at')->nullable();
            $table->text('observacion_resolucion')->nullable();
            $table->timestamps();

            $table->index(['proforma_id', 'estado']);
            $table->index(['proforma_item_id', 'estado']);
        });

        // El permiso nace existiendo aunque la instalación ya esté sembrada.
        $ahora = now();
        DB::table('permisos')->insertOrIgnore([
            'slug' => 'proformas.desbloquear_aprobado',
            'modulo' => 'proformas',
            'accion' => 'desbloquear_aprobado',
            'nombre' => 'Proformas - Autorizar cambio de un trabajo aprobado',
            'updated_at' => $ahora,
            'created_at' => $ahora,
        ]);

        $permisoId = DB::table('permisos')
            ->where('slug', 'proformas.desbloquear_aprobado')
            ->value('id');
        if (! $permisoId) {
            return;
        }

        // Lo concede la gerencia.
        $gerenteId = DB::table('roles')->where('slug', 'gerente_general')->value('id');
        if ($gerenteId) {
            DB::table('permiso_rol')->insertOrIgnore([
                'rol_id' => $gerenteId,
                'permiso_id' => $permisoId,
            ]);
        }

        // Separación de funciones: el jefe de taller solicita, nunca autoriza.
        // RolSeeder le da 'proformas.*', así que aquí se le retira de forma
        // explícita, igual que con la excepción de ratio.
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
        Schema::dropIfExists('proforma_item_desbloqueos');
        // El permiso y su historia no se eliminan en un rollback: quitar una
        // facultad de producción exige una decisión explícita.
    }
};
