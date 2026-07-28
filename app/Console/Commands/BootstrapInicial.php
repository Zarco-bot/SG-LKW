<?php

namespace App\Console\Commands;

use App\Models\ParametroProforma;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Sucursal;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BootstrapInicial extends Command
{
    protected $signature = 'lkw:bootstrap-inicial
        {--confirm= : Escriba INICIALIZAR para confirmar una instalación nueva}';

    protected $description = 'Migra e inicializa de forma controlada una base de datos vacía de SG-LKW';

    public function handle(): int
    {
        if ($this->option('confirm') !== 'INICIALIZAR') {
            $this->error('Operación cancelada. Debe indicar --confirm=INICIALIZAR.');

            return self::FAILURE;
        }

        $email = (string) config('lkw.seed_admin.email');
        $password = (string) config('lkw.seed_admin.password');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('SEED_ADMIN_EMAIL no contiene un correo válido.');

            return self::FAILURE;
        }

        if (! $this->passwordInicialSegura($password)) {
            $this->error(
                'SEED_ADMIN_PASSWORD debe tener al menos 12 caracteres, mayúscula, '
                .'minúscula y número, y no puede conservar un valor CAMBIAR.'
            );

            return self::FAILURE;
        }

        $conexion = (string) config('database.default');
        $base = (string) config("database.connections.{$conexion}.database");
        if (app()->environment('testing') && ! $this->esBaseDePruebasSegura($conexion, $base)) {
            $this->error(
                'Protección de pruebas: se rechazó la inicialización porque la '
                .'base no es SQLite en memoria ni tiene "test" en su nombre.'
            );

            return self::FAILURE;
        }

        if ($this->call('migrate', [
            '--database' => $conexion,
            '--force' => true,
        ]) !== self::SUCCESS) {
            return self::FAILURE;
        }

        // La migración 022 crea un único permiso técnico para instalaciones
        // existentes. Esa fila aislada también aparece en una base nueva y no
        // significa que la inicialización ya haya ocurrido.
        $tieneDatosPrevios = Sucursal::withTrashed()->exists()
            || Rol::withTrashed()->exists()
            || User::withTrashed()->exists()
            || ParametroProforma::query()->exists()
            || Permiso::where('slug', '!=', 'ordenes_servicio.aprobar_excepcion_ratio')->exists();

        if ($tieneDatosPrevios) {
            $this->error(
                'La inicialización fue rechazada porque la base ya contiene catálogos '
                .'o usuarios. Para actualizar una instalación existente use solo migrate.'
            );

            return self::FAILURE;
        }

        DB::transaction(function (): void {
            $seeder = app(DatabaseSeeder::class);
            $seeder->setContainer(app());
            $seeder->setCommand($this);
            $seeder->run();
        });

        $this->info('Instalación inicial completada: sucursales, permisos, roles, parámetros y administrador creados.');
        $this->warn('Retire SEED_ADMIN_PASSWORD del archivo de entorno y cambie la contraseña en el primer ingreso.');

        return self::SUCCESS;
    }

    private function passwordInicialSegura(string $password): bool
    {
        return strlen($password) >= 12
            && preg_match('/[A-Z]/', $password) === 1
            && preg_match('/[a-z]/', $password) === 1
            && preg_match('/[0-9]/', $password) === 1
            && ! str_contains(strtoupper($password), 'CAMBIAR');
    }

    private function esBaseDePruebasSegura(string $conexion, string $base): bool
    {
        if ($conexion === 'sqlite') {
            return $base === ':memory:' || str_contains(strtolower($base), 'test');
        }

        return str_contains(strtolower($base), 'test');
    }
}
