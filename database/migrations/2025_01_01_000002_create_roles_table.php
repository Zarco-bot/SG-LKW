<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Roles dinamicos: la lista no esta limitada y puede ampliarse sin
 * reprogramar. Un rol de sistema (superadmin) no puede eliminarse.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();      // ej: jefe_taller
            $table->string('nombre', 100);
            $table->string('descripcion', 255)->nullable();
            // Alcance por defecto: 'sucursal' (solo la suya) | 'nacional' (varias)
            $table->string('alcance', 20)->default('sucursal');
            $table->boolean('es_sistema')->default(false);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
