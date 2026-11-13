<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parametros_proforma', function (Blueprint $table) {
            // Se dejan vacíos los valores que LKW todavía no proporcionó.
            // El C/UT histórico en bolivianos sigue siendo válido.
            $table->decimal('valor_ut_usd', 14, 4)->nullable();
            $table->decimal('tipo_cambio', 14, 6)->nullable();
            $table->json('factores_reventa')->nullable();
            $table->text('metas_objetivos')->nullable();
        });
        Schema::table('proformas', function (Blueprint $table) {
            $table->json('parametros_economicos_snapshot')->nullable();
        });
        Schema::table('ordenes_servicio', function (Blueprint $table) {
            $table->text('antecedentes_servicio')->nullable();
            $table->text('acciones_realizadas')->nullable();
            $table->text('conclusiones_servicio')->nullable();
            $table->text('repuestos_utilizados')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ordenes_servicio', fn (Blueprint $table) => $table->dropColumn([
            'antecedentes_servicio', 'acciones_realizadas', 'conclusiones_servicio', 'repuestos_utilizados',
        ]));
        Schema::table('proformas', fn (Blueprint $table) => $table->dropColumn('parametros_economicos_snapshot'));
        Schema::table('parametros_proforma', fn (Blueprint $table) => $table->dropColumn([
            'valor_ut_usd', 'tipo_cambio', 'factores_reventa', 'metas_objetivos',
        ]));
    }
};
