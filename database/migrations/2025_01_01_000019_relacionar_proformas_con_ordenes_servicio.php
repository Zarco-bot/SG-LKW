<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proformas', function (Blueprint $table) {
            $table->foreignId('orden_servicio_id')
                ->nullable()
                ->after('referencia_os')
                ->constrained('ordenes_servicio')
                ->nullOnDelete();
            $table->string('etapa_servicio', 20)->default('parte_1')->after('orden_servicio_id');
            $table->unsignedSmallInteger('revision')->default(1)->after('etapa_servicio');
            $table->boolean('es_prueba')->default(false)->after('revision');

            $table->index(['orden_servicio_id', 'etapa_servicio', 'estado']);
            $table->index(['es_prueba', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::table('proformas', function (Blueprint $table) {
            $table->dropIndex(['orden_servicio_id', 'etapa_servicio', 'estado']);
            $table->dropIndex(['es_prueba', 'estado']);
            $table->dropConstrainedForeignId('orden_servicio_id');
            $table->dropColumn(['etapa_servicio', 'revision', 'es_prueba']);
        });
    }
};
