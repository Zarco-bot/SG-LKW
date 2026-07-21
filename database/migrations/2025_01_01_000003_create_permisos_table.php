<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catalogo de permisos granulares. Un permiso es "modulo.accion"
 * (ej: usuarios.crear) y se asigna a roles via permiso_rol.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permisos', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();     // ej: usuarios.crear
            $table->string('modulo', 60)->index();
            $table->string('accion', 60);
            $table->string('nombre', 150);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permisos');
    }
};
