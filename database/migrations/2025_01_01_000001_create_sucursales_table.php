<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sucursales de LKW Bolivia. Tabla base del control de acceso multi-sucursal.
 * Datos iniciales (La Paz, Cochabamba, Santa Cruz) via SucursalSeeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sucursales', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 10)->unique();   // LPZ, CBB, SCZ
            $table->string('nombre', 100);
            $table->string('ciudad', 100);
            $table->string('direccion', 255)->nullable();
            $table->string('telefono', 30)->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();   // borrado logico: conserva historial
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sucursales');
    }
};
