<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordenes_servicio', function (Blueprint $table) {
            $table->foreignId('proforma_final_id')
                ->nullable()
                ->after('proforma_inicial_id')
                ->constrained('proformas')
                ->restrictOnDelete();

            $table->string('forma_contacto_cliente', 80)->nullable()->after('etapa');
            $table->date('fecha_ingreso_coordinada')->nullable()->after('forma_contacto_cliente');
            $table->time('hora_ingreso_coordinada')->nullable()->after('fecha_ingreso_coordinada');
            $table->string('cliente_contacto', 180)->nullable()->after('cliente_nombre');
            $table->unsignedInteger('vehiculo_cilindrada_cc')->nullable()->after('vehiculo_horas');
            $table->string('vehiculo_numero_empresa', 80)->nullable()->after('vehiculo_cilindrada_cc');
            $table->string('vehiculo_procedencia', 120)->nullable()->after('vehiculo_numero_empresa');
            $table->string('implemento_color', 80)->nullable()->after('implemento_anio');
            $table->string('implemento_numero_empresa', 80)->nullable()->after('implemento_color');
            $table->string('implemento_procedencia', 120)->nullable()->after('implemento_numero_empresa');
            $table->string('implemento_chasis', 80)->nullable()->after('implemento_procedencia');

            $table->decimal('costo_total_interno', 16, 2)->nullable()->after('datos_adicionales');
            $table->decimal('total_final', 16, 2)->nullable()->after('costo_total_interno');
            $table->decimal('umbral_beneficio_cierre', 12, 4)->nullable()->after('indicador_beneficio');
            $table->unsignedInteger('lock_version')->default(0)->after('umbral_beneficio_cierre');

            $table->foreignId('lista_cierre_por')
                ->nullable()
                ->after('lista_cierre_at')
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('cerrada_por')
                ->nullable()
                ->after('cerrada_at')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('anulada_at')->nullable()->after('cerrada_por');
            $table->foreignId('anulada_por')
                ->nullable()
                ->after('anulada_at')
                ->constrained('users')
                ->nullOnDelete();
            $table->text('motivo_anulacion')->nullable()->after('anulada_por');
            $table->date('fecha_entrega_real')->nullable()->after('motivo_anulacion');
            $table->time('hora_entrega_real')->nullable()->after('fecha_entrega_real');
            $table->unsignedBigInteger('vehiculo_kilometraje_salida')->nullable()->after('hora_entrega_real');
            $table->decimal('vehiculo_horas_salida', 12, 2)->nullable()->after('vehiculo_kilometraje_salida');
            $table->string('jefe_taller_responsable', 180)->nullable()->after('vehiculo_horas_salida');
            $table->string('tecnico_asignado', 180)->nullable()->after('jefe_taller_responsable');
            $table->boolean('conformidad_cliente')->default(false)->after('tecnico_asignado');
            $table->timestamp('conformidad_cliente_at')->nullable()->after('conformidad_cliente');

            $table->index(['sucursal_id', 'proforma_final_id']);
        });

        Schema::create('orden_servicio_aprobaciones_ratio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_servicio_id')
                ->constrained('ordenes_servicio')
                ->cascadeOnDelete();
            $table->foreignId('proforma_final_id')
                ->constrained('proformas')
                ->restrictOnDelete();
            $table->foreignId('solicitada_por')->constrained('users')->restrictOnDelete();
            $table->decimal('total_final', 16, 2);
            $table->decimal('costo_total_interno', 16, 2);
            $table->decimal('indicador_beneficio', 12, 4);
            $table->decimal('umbral_beneficio', 12, 4);
            $table->text('motivo');
            $table->string('estado', 20)->default('pendiente');
            $table->foreignId('resuelta_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resuelta_at')->nullable();
            $table->text('observacion_resolucion')->nullable();
            $table->timestamps();

            $table->index(['orden_servicio_id', 'estado']);
        });

        Schema::create('orden_servicio_cierres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_servicio_id')
                ->constrained('ordenes_servicio')
                ->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->foreignId('proforma_final_id')
                ->constrained('proformas')
                ->restrictOnDelete();
            $table->foreignId('cerrada_por')->constrained('users')->restrictOnDelete();
            $table->foreignId('aprobacion_ratio_id')
                ->nullable()
                ->constrained('orden_servicio_aprobaciones_ratio')
                ->restrictOnDelete();
            $table->decimal('total_final', 16, 2);
            $table->decimal('costo_total_interno', 16, 2);
            $table->decimal('indicador_beneficio', 12, 4);
            $table->decimal('umbral_beneficio', 12, 4);
            $table->json('documento_snapshot');
            $table->char('documento_hash', 64);
            $table->timestamp('cerrada_at');
            $table->timestamp('reabierta_at')->nullable();
            $table->foreignId('reabierta_por')->nullable()->constrained('users')->nullOnDelete();
            $table->text('motivo_reapertura')->nullable();
            $table->timestamps();

            $table->unique(['orden_servicio_id', 'version']);
            $table->index(['orden_servicio_id', 'cerrada_at']);
            $table->unique('documento_hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orden_servicio_cierres');
        Schema::dropIfExists('orden_servicio_aprobaciones_ratio');

        Schema::table('ordenes_servicio', function (Blueprint $table) {
            $table->dropIndex(['sucursal_id', 'proforma_final_id']);
            $table->dropConstrainedForeignId('proforma_final_id');
            $table->dropConstrainedForeignId('lista_cierre_por');
            $table->dropConstrainedForeignId('cerrada_por');
            $table->dropConstrainedForeignId('anulada_por');
            $table->dropColumn([
                'forma_contacto_cliente',
                'fecha_ingreso_coordinada',
                'hora_ingreso_coordinada',
                'cliente_contacto',
                'vehiculo_cilindrada_cc',
                'vehiculo_numero_empresa',
                'vehiculo_procedencia',
                'implemento_color',
                'implemento_numero_empresa',
                'implemento_procedencia',
                'implemento_chasis',
                'costo_total_interno',
                'total_final',
                'umbral_beneficio_cierre',
                'lock_version',
                'anulada_at',
                'motivo_anulacion',
                'fecha_entrega_real',
                'hora_entrega_real',
                'vehiculo_kilometraje_salida',
                'vehiculo_horas_salida',
                'jefe_taller_responsable',
                'tecnico_asignado',
                'conformidad_cliente',
                'conformidad_cliente_at',
            ]);
        });
    }
};
