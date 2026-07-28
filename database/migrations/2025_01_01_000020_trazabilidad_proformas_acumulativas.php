<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proformas', function (Blueprint $table) {
            $table->foreignId('proforma_anterior_id')
                ->nullable()
                ->after('orden_servicio_id')
                ->constrained('proformas')
                ->nullOnDelete();

            // Los motores soportados permiten varias filas con
            // orden_servicio_id NULL; las revisiones solo son unicas dentro
            // de una Orden de Servicio real.
            $table->unique(
                ['orden_servicio_id', 'revision'],
                'proformas_orden_revision_unique'
            );
        });

        Schema::table('proforma_items', function (Blueprint $table) {
            $table->foreignId('item_origen_id')
                ->nullable()
                ->after('proforma_id')
                ->constrained('proforma_items')
                ->nullOnDelete();
            $table->boolean('es_heredado')->default(false)->after('item_origen_id');
        });
    }

    public function down(): void
    {
        Schema::table('proforma_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('item_origen_id');
            $table->dropColumn('es_heredado');
        });

        Schema::table('proformas', function (Blueprint $table) {
            $table->dropUnique('proformas_orden_revision_unique');
            $table->dropConstrainedForeignId('proforma_anterior_id');
        });
    }
};
