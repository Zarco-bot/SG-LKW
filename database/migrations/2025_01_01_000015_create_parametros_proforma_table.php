<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de parámetros globales. Al crear una proforma se copia el C/UT
 * vigente; cambiarlo después no altera documentos anteriores.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parametros_proforma', function (Blueprint $table) {
            $table->id();
            $table->decimal('costo_por_ut', 14, 2);
            $table->decimal('umbral_beneficio', 8, 4)->default(2);
            $table->timestamp('vigente_desde');
            $table->timestamp('vigente_hasta')->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['vigente_desde', 'vigente_hasta']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parametros_proforma');
    }
};
