<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proforma_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proforma_id')->constrained('proformas')->cascadeOnDelete();
            $table->string('tipo', 40);
            $table->unsignedSmallInteger('posicion');
            $table->string('descripcion', 500);
            $table->decimal('cantidad', 14, 3)->default(1);
            $table->string('unidad', 40)->nullable();
            $table->decimal('ut', 12, 3)->nullable();
            $table->string('codigo_vw', 80)->nullable();
            $table->string('codigo_lkw', 80)->nullable();
            $table->decimal('precio_unitario', 16, 2)->default(0);
            $table->decimal('total', 16, 2)->default(0);

            // Datos internos. La selección del proveedor siempre es explícita.
            $table->json('cotizaciones')->nullable();
            $table->string('proveedor_elegido', 120)->nullable();
            $table->decimal('costo_compra_unitario', 16, 2)->nullable();
            $table->string('estado_compra', 30)->nullable();
            $table->string('decision_cliente', 30)->default('pendiente');
            $table->timestamps();

            $table->unique(['proforma_id', 'tipo', 'posicion']);
            $table->index(['proforma_id', 'tipo']);
        });

        Schema::create('proforma_aceptaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proforma_id')->constrained('proformas')->cascadeOnDelete();
            $table->foreignId('registrada_por')->constrained('users')->restrictOnDelete();
            $table->string('metodo', 60)->default('registro_manual_pendiente');
            $table->string('referencia', 255)->nullable();
            $table->text('observacion')->nullable();
            $table->timestamp('aceptada_at');
            $table->timestamps();

            $table->unique('proforma_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proforma_aceptaciones');
        Schema::dropIfExists('proforma_items');
    }
};
