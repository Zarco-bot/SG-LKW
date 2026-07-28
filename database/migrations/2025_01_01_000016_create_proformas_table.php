<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proformas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->foreignId('vehiculo_id')->constrained('vehiculos')->restrictOnDelete();
            $table->foreignId('creado_por')->constrained('users')->restrictOnDelete();
            $table->foreignId('actualizado_por')->nullable()->constrained('users')->nullOnDelete();

            $table->unsignedSmallInteger('gestion');
            $table->unsignedInteger('correlativo');
            $table->string('numero', 40);
            $table->string('estado', 30)->default('borrador');
            $table->date('fecha');
            $table->unsignedSmallInteger('validez_dias')->default(10);
            $table->string('referencia_os', 40)->nullable();

            // Copia histórica del cliente.
            $table->string('cliente_nombre', 180);
            $table->string('cliente_empresa', 180)->nullable();
            $table->string('cliente_contacto', 180)->nullable();
            $table->string('cliente_nit', 40)->nullable();
            $table->string('cliente_celular', 80)->nullable();
            $table->string('cliente_telefono', 80)->nullable();
            $table->string('cliente_direccion', 255)->nullable();
            $table->string('cliente_email', 180)->nullable();

            // Copia histórica del camión.
            $table->string('vehiculo_marca_serie', 120)->nullable();
            $table->string('vehiculo_modelo', 120)->nullable();
            $table->unsignedSmallInteger('vehiculo_anio')->nullable();
            $table->string('vehiculo_motor', 120)->nullable();
            $table->string('vehiculo_color', 80)->nullable();
            $table->string('vehiculo_chasis', 80)->nullable();
            $table->string('vehiculo_placa', 30)->nullable();
            $table->unsignedBigInteger('vehiculo_kilometraje')->nullable();

            // El implemento puede variar y queda como parte del documento.
            $table->string('implemento_descripcion', 180)->nullable();
            $table->string('implemento_marca', 120)->nullable();
            $table->string('implemento_modelo', 120)->nullable();
            $table->unsignedSmallInteger('implemento_anio')->nullable();

            // Parámetros y totales históricos.
            $table->decimal('costo_por_ut_snapshot', 14, 2);
            $table->decimal('umbral_beneficio_snapshot', 8, 4)->default(2);
            $table->decimal('subtotal', 16, 2)->default(0);
            $table->decimal('descuento', 16, 2)->default(0);
            $table->decimal('total', 16, 2)->default(0);
            $table->decimal('costo_interno_repuestos', 16, 2)->default(0);
            $table->decimal('indicador_beneficio', 12, 4)->nullable();

            $table->string('forma_pago', 180)->default('Contra entrega de la unidad');
            $table->text('nota_cliente')->nullable();
            $table->text('observaciones_internas')->nullable();
            $table->timestamp('enviada_at')->nullable();
            $table->timestamp('aceptada_at')->nullable();
            $table->timestamp('anulada_at')->nullable();
            $table->foreignId('anulada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo_anulacion', 500)->nullable();
            $table->timestamps();

            $table->unique(['sucursal_id', 'gestion', 'correlativo']);
            $table->unique(['sucursal_id', 'numero']);
            $table->index(['sucursal_id', 'estado', 'fecha']);
            $table->index(['sucursal_id', 'cliente_id']);
            $table->index(['sucursal_id', 'vehiculo_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proformas');
    }
};
