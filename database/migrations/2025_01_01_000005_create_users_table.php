<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Usuarios del sistema. Registro publico deshabilitado: las cuentas las crea
 * el administrador. rol_id/sucursal_id son el rol y la sucursal principal;
 * user_sucursal agrega sucursales autorizadas adicionales.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('email', 255)->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();

            // Control de acceso
            $table->foreignId('rol_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->foreignId('sucursal_id')->nullable()->constrained('sucursales')->nullOnDelete();
            // NULL = hereda el alcance del rol; 'sucursal' | 'nacional' lo fuerza
            $table->string('alcance', 20)->nullable();
            $table->boolean('activo')->default(true);
            $table->boolean('must_change_password')->default(false);
            $table->timestamp('last_login_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index('activo');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
