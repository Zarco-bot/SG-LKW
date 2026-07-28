<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ordenes_servicio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->foreignId('vehiculo_id')->constrained('vehiculos')->restrictOnDelete();
            $table->foreignId('proforma_inicial_id')->unique()->constrained('proformas')->restrictOnDelete();
            $table->foreignId('creado_por')->constrained('users')->restrictOnDelete();
            $table->foreignId('actualizado_por')->nullable()->constrained('users')->nullOnDelete();

            $table->unsignedSmallInteger('gestion');
            $table->unsignedInteger('correlativo');
            $table->string('numero', 50);
            $table->string('nombre', 180)->nullable();
            $table->boolean('es_prueba')->default(false);
            $table->string('estado', 30)->default('abierta');
            $table->unsignedTinyInteger('etapa')->default(2);

            $table->date('fecha_recepcion');
            $table->time('hora_recepcion')->nullable();
            $table->date('fecha_estimada_entrega')->nullable();
            $table->time('hora_estimada_entrega')->nullable();

            // Copia histórica del cliente y del vehículo al abrir la OS.
            $table->string('cliente_nombre', 180);
            $table->string('cliente_empresa', 180)->nullable();
            $table->string('cliente_nit', 40)->nullable();
            $table->string('cliente_celular', 80)->nullable();
            $table->string('cliente_telefono', 80)->nullable();
            $table->string('cliente_direccion', 255)->nullable();
            $table->string('cliente_email', 180)->nullable();

            $table->string('vehiculo_marca_serie', 120)->nullable();
            $table->string('vehiculo_modelo', 120)->nullable();
            $table->unsignedSmallInteger('vehiculo_anio')->nullable();
            $table->string('vehiculo_motor', 120)->nullable();
            $table->string('vehiculo_color', 80)->nullable();
            $table->string('vehiculo_chasis', 80)->nullable();
            $table->string('vehiculo_placa', 30)->nullable();
            $table->unsignedBigInteger('vehiculo_kilometraje')->nullable();
            $table->decimal('vehiculo_horas', 12, 2)->nullable();

            $table->string('implemento_descripcion', 180)->nullable();
            $table->string('implemento_marca', 120)->nullable();
            $table->string('implemento_modelo', 120)->nullable();
            $table->unsignedSmallInteger('implemento_anio')->nullable();

            // Información propia de recepción de la Orden de Servicio.
            $table->string('numero_orden_cliente', 80)->nullable();
            $table->string('codigo_cliente', 80)->nullable();
            $table->string('numero_factura', 80)->nullable();
            $table->unsignedTinyInteger('cantidad_llaves')->default(1);
            $table->decimal('nivel_combustible', 5, 2)->nullable();
            $table->json('inventario_recepcion')->nullable();
            $table->text('observaciones_recepcion')->nullable();
            $table->text('diagnostico_actual')->nullable();
            $table->text('recomendaciones')->nullable();
            $table->json('datos_adicionales')->nullable();

            // La fórmula definitiva del indicador todavía debe confirmarse con LKW.
            $table->decimal('indicador_beneficio', 12, 4)->nullable();
            $table->timestamp('lista_cierre_at')->nullable();
            $table->timestamp('cerrada_at')->nullable();
            $table->timestamps();

            $table->unique(['sucursal_id', 'gestion', 'correlativo']);
            $table->unique(['sucursal_id', 'numero']);
            $table->index(['sucursal_id', 'estado', 'fecha_recepcion']);
            $table->index(['sucursal_id', 'cliente_id']);
            $table->index(['sucursal_id', 'vehiculo_id']);
            $table->index(['es_prueba', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ordenes_servicio');
    }
};
