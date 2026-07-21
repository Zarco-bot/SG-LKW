<?php

namespace App\Support\Importacion;

/**
 * Contrato para importar un tipo de dato. Cada modulo de fases posteriores
 * (clientes, vehiculos, repuestos...) implementara esta interfaz y se
 * registrara en config/importacion.php, sin tocar el motor de importacion.
 */
interface ImportadorLote
{
    /** Reglas de validacion aplicadas a CADA fila (formato Validator de Laravel). */
    public function reglas(): array;

    /** Persiste una fila ya validada. Debe ser idempotente por clave de negocio. */
    public function persistir(array $fila): void;
}
