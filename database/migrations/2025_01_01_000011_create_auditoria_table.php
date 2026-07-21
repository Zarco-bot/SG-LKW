<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bitacora de auditoria (solo lectura desde la aplicacion): inicios de sesion,
 * intentos fallidos, bloqueos, accesos denegados y operaciones sensibles.
 * Registra quien, que, cuando, resultado, IP, sucursal activa y, en cambios
 * sensibles, la informacion anterior y la nueva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auditoria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('email', 255)->nullable();   // para intentos con cuentas inexistentes
            $table->string('accion', 60)->index();
            $table->string('modulo', 60)->nullable()->index();
            $table->string('descripcion', 500)->nullable();
            $table->string('resultado', 20)->default('ok')->index(); // ok|fallo|denegado|bloqueado
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->unsignedBigInteger('sucursal_id')->nullable()->index();
            $table->json('datos_antes')->nullable();
            $table->json('datos_despues')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auditoria');
    }
};
