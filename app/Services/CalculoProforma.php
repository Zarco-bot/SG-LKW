<?php

namespace App\Services;

use App\Models\ProformaItem;

/**
 * Cálculos confiables de la proforma. El navegador da respuesta inmediata,
 * pero estos valores del servidor son los únicos que se guardan.
 */
class CalculoProforma
{
    public function calcular(array $items, float $costoPorUt, float $descuento = 0): array
    {
        $normalizados = [];
        $subtotal = 0.0;
        $costoInternoRepuestos = 0.0;
        $posiciones = [];

        foreach ($items as $item) {
            $tipo = (string) ($item['tipo'] ?? '');
            $descripcion = trim((string) ($item['descripcion'] ?? ''));
            if ($descripcion === '' || ! in_array($tipo, ProformaItem::TIPOS, true)) {
                continue;
            }

            $cantidad = max(0, (float) ($item['cantidad'] ?? 1));
            $ut = isset($item['ut']) && $item['ut'] !== '' ? max(0, (float) $item['ut']) : null;
            $precioUnitario = max(0, (float) ($item['precio_unitario'] ?? 0));

            if ($tipo === 'mano_obra') {
                $cantidad = 1;
                $precioUnitario = $costoPorUt;
                $total = round(($ut ?? 0) * $costoPorUt, 2);
            } else {
                $total = round($cantidad * $precioUnitario, 2);
            }

            $costoCompra = isset($item['costo_compra_unitario']) && $item['costo_compra_unitario'] !== ''
                ? max(0, (float) $item['costo_compra_unitario'])
                : null;

            $cotizaciones = array_values(array_filter([
                $this->cotizacion('Hansa', $item['cotizacion_hansa'] ?? null),
                $this->cotizacion('Covimor', $item['cotizacion_covimor'] ?? null),
            ]));

            $posiciones[$tipo] = ($posiciones[$tipo] ?? 0) + 1;
            $normalizados[] = [
                'tipo' => $tipo,
                'posicion' => $posiciones[$tipo],
                'descripcion' => $descripcion,
                'cantidad' => $cantidad,
                'unidad' => $this->texto($item['unidad'] ?? null),
                'ut' => $ut,
                'codigo_vw' => $this->texto($item['codigo_vw'] ?? null),
                'codigo_lkw' => $this->texto($item['codigo_lkw'] ?? null),
                'precio_unitario' => $precioUnitario,
                'total' => $total,
                'cotizaciones' => $cotizaciones ?: null,
                'proveedor_elegido' => $this->texto($item['proveedor_elegido'] ?? null),
                'costo_compra_unitario' => $costoCompra,
                'estado_compra' => $this->texto($item['estado_compra'] ?? null),
                'decision_cliente' => in_array(
                    $item['decision_cliente'] ?? null,
                    ['pendiente', 'aceptado', 'rechazado'],
                    true
                ) ? $item['decision_cliente'] : 'pendiente',
            ];

            $subtotal += $total;
            if ($tipo === 'repuesto' && $costoCompra !== null) {
                $costoInternoRepuestos += round($cantidad * $costoCompra, 2);
            }
        }

        $descuento = min(max(0, $descuento), $subtotal);

        return [
            'items' => $normalizados,
            'subtotal' => round($subtotal, 2),
            'descuento' => round($descuento, 2),
            'total' => round($subtotal - $descuento, 2),
            'costo_interno_repuestos' => round($costoInternoRepuestos, 2),
            // La fórmula corporativa todavía no fue confirmada por LKW.
            'indicador_beneficio' => null,
        ];
    }

    protected function cotizacion(string $proveedor, mixed $monto): ?array
    {
        if ($monto === null || $monto === '' || ! is_numeric($monto)) {
            return null;
        }

        return ['proveedor' => $proveedor, 'monto' => max(0, round((float) $monto, 2))];
    }

    protected function texto(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' ? null : $texto;
    }
}
