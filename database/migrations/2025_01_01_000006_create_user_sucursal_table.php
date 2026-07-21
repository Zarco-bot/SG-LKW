<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sucursales adicionales autorizadas para un usuario (ademas de su sucursal
 * principal). Un usuario de alcance nacional puede tener aqui todas las
 * sucursales que puede operar; un usuario local normalmente no tiene filas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_sucursal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('sucursal_id')->constrained('sucursales')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'sucursal_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_sucursal');
    }
};
