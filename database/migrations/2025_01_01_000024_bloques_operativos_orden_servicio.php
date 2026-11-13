<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bloques operativos del formulario impreso de la Orden de Servicio.
 *
 * El papel trae cuatro bloques de casillas (inventario, mantenimiento
 * preventivo, lubricación y lavado) y dos listas abiertas (mantenimiento
 * correctivo y servicios recomendados).
 *
 * Los cuatro de casillas comparten estructura, así que van en una sola tabla
 * con categoría. Las dos listas tienen campos propios y van aparte.
 *
 * Todo es aditivo: las OS existentes siguen funcionando sin una sola fila aquí,
 * y su inventario se sigue leyendo de ordenes_servicio.inventario_recepcion.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('os_checklist_respuestas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_servicio_id')
                ->constrained('ordenes_servicio')
                ->cascadeOnDelete();

            // inventario | preventivo | lubricacion | lavado_mantenimiento | lavado_entrega
            $table->string('categoria', 40);
            $table->string('item_clave', 60);
            // Se guarda la etiqueta vigente al registrar: si el catálogo cambia
            // de redacción, el documento histórico sigue diciendo lo que decía.
            $table->string('item_etiqueta', 120);
            // si | no | revision | cambio
            $table->string('valor', 20);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->string('observacion', 255)->nullable();
            $table->unsignedSmallInteger('catalogo_version')->default(1);
            $table->timestamps();

            $table->unique(['orden_servicio_id', 'categoria', 'item_clave'], 'os_checklist_unico');
            $table->index(['orden_servicio_id', 'categoria', 'orden'], 'os_checklist_orden');
        });

        Schema::create('os_trabajos_correctivos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_servicio_id')
                ->constrained('ordenes_servicio')
                ->cascadeOnDelete();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->string('descripcion', 500);
            $table->timestamps();

            $table->index(['orden_servicio_id', 'orden']);
        });

        Schema::create('os_servicios_recomendados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_servicio_id')
                ->constrained('ordenes_servicio')
                ->cascadeOnDelete();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->string('descripcion', 500);
            // El papel anota "Km / h": puede venir uno, otro o ninguno.
            $table->unsignedBigInteger('kilometraje')->nullable();
            $table->decimal('horas', 12, 2)->nullable();
            $table->timestamps();

            $table->index(['orden_servicio_id', 'orden']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('os_servicios_recomendados');
        Schema::dropIfExists('os_trabajos_correctivos');
        Schema::dropIfExists('os_checklist_respuestas');
    }
};
