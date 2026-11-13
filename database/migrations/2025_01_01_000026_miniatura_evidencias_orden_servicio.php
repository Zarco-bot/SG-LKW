<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Miniatura de las fotografías del estado del vehículo.
 *
 * La hoja enseña recuadros pequeños; servir la foto original para eso descarga
 * megabytes de más. Se guarda una copia reducida junto a la original.
 *
 * La columna es opcional a propósito: si GD no está compilada, o la foto ya era
 * pequeña, queda en NULL y la hoja recurre a la imagen original. Ninguna
 * fotografía existente necesita reproceso.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('os_evidencias', function (Blueprint $table) {
            $table->string('ruta_miniatura', 255)->nullable()->after('ruta');
        });
    }

    public function down(): void
    {
        Schema::table('os_evidencias', function (Blueprint $table) {
            $table->dropColumn('ruta_miniatura');
        });
    }
};
