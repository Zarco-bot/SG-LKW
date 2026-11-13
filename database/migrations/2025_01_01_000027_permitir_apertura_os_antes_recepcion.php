<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordenes_servicio', function (Blueprint $table) {
            $table->date('fecha_recepcion')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Las atenciones sin recepción son datos válidos. No se inventa una
        // fecha ni se eliminan registros para volver a imponer NOT NULL.
    }
};
