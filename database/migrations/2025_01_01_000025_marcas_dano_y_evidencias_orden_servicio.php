<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Estado físico del vehículo en la recepción.
 *
 * El formulario impreso trae el dibujo del camión con sus cuatro vistas y, en
 * papel, el jefe de taller marca ahí los golpes con un bolígrafo. Esta
 * migración digitaliza esas dos formas de dejar constancia:
 *
 *   os_marcas_dano  las marcas sobre el diagrama, en porcentaje del ancho y
 *                   del alto, para que caigan en el mismo punto en cualquier
 *                   pantalla y al imprimir.
 *   os_evidencias   las fotografías reales del daño, con la ruta del archivo.
 *                   No se guarda la imagen en la base: solo dónde está.
 *
 * Todo es aditivo. Las OS existentes siguen funcionando sin una sola fila aquí.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('os_marcas_dano', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_servicio_id')
                ->constrained('ordenes_servicio')
                ->cascadeOnDelete();

            // Cuadrante del diagrama donde cayó la marca. Se deduce de la
            // posición, no se teclea: lateral_izq | frontal | posterior | lateral_der
            $table->string('vista', 20);

            // Porcentaje 0–100 sobre el ancho y el alto de la imagen. Al ser
            // relativo, la marca no se descoloca si el diagrama se reemplaza
            // por uno de otra resolución.
            $table->decimal('pos_x', 5, 2);
            $table->decimal('pos_y', 5, 2);

            $table->string('tipo', 30);
            // Igual que el checklist: la etiqueta vigente queda congelada, así
            // el documento histórico sigue diciendo lo que decía.
            $table->string('tipo_etiqueta', 60);
            $table->string('observacion', 200)->nullable();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->unsignedSmallInteger('catalogo_version')->default(1);
            $table->timestamps();

            $table->index(['orden_servicio_id', 'orden'], 'os_marcas_orden');
        });

        Schema::create('os_evidencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_servicio_id')
                ->constrained('ordenes_servicio')
                ->cascadeOnDelete();

            // Queda grabado en qué disco se guardó. El día que LKW contrate el
            // almacenamiento de objetos, las fotos viejas se siguen sirviendo
            // desde donde estaban sin migrar nada a la fuerza.
            $table->string('disco', 30);
            $table->string('ruta', 255);
            $table->string('nombre_original', 255);
            $table->string('mime', 80);
            $table->unsignedInteger('tamano_bytes')->default(0);
            $table->unsignedSmallInteger('ancho')->nullable();
            $table->unsignedSmallInteger('alto')->nullable();
            $table->string('descripcion', 200)->nullable();
            $table->unsignedSmallInteger('orden')->default(0);

            $table->foreignId('subido_por')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['orden_servicio_id', 'orden'], 'os_evidencias_orden');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('os_evidencias');
        Schema::dropIfExists('os_marcas_dano');
    }
};
