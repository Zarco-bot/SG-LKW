<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Datos maestros mínimos para reutilizar la información que hoy se vuelve a
 * escribir en cada proforma. Permanecen separados por sucursal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            $table->string('nombre', 180);
            $table->string('empresa', 180)->nullable();
            $table->string('persona_contacto', 180)->nullable();
            $table->string('nit', 40)->nullable();
            $table->string('celular', 80)->nullable();
            $table->string('telefono', 80)->nullable();
            $table->string('direccion', 255)->nullable();
            $table->string('email', 180)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['sucursal_id', 'nombre']);
            $table->unique(['sucursal_id', 'nit']);
        });

        Schema::create('vehiculos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->string('marca_serie', 120)->nullable();
            $table->string('modelo', 120)->nullable();
            $table->unsignedSmallInteger('anio')->nullable();
            $table->string('motor', 120)->nullable();
            $table->string('color', 80)->nullable();
            $table->string('chasis', 80)->nullable();
            $table->string('placa', 30)->nullable();
            $table->unsignedBigInteger('kilometraje')->nullable();
            $table->string('numero_empresa', 80)->nullable();
            $table->string('procedencia', 120)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['sucursal_id', 'cliente_id']);
            $table->unique(['sucursal_id', 'placa']);
            $table->unique(['sucursal_id', 'chasis']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehiculos');
        Schema::dropIfExists('clientes');
    }
};
