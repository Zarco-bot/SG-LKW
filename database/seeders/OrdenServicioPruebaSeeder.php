<?php

namespace Database\Seeders;

use App\Models\Cliente;
use App\Models\OrdenServicio;
use App\Models\ParametroProforma;
use App\Models\Proforma;
use App\Models\Sucursal;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Crea o restablece un recorrido completo de demostración.
 *
 * No se llama desde DatabaseSeeder y está bloqueado fuera de local/testing.
 * Se ejecuta expresamente con:
 * php artisan db:seed --class=OrdenServicioPruebaSeeder
 */
class OrdenServicioPruebaSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException(
                'Los datos de Orden de Servicio prueba solo pueden crearse en local o testing.'
            );
        }

        $this->call(ClienteProformaPruebaSeeder::class);

        DB::transaction(function () {
            $sucursal = Sucursal::where('codigo', 'CBB')->firstOrFail();
            $usuario = User::where('activo', true)
                ->whereHas('rol', fn ($query) => $query->where('slug', 'superadmin'))
                ->first()
                ?? User::where('activo', true)->firstOrFail();
            $parametro = ParametroProforma::actual();
            $momentoAceptacion = now()->subDay();

            $cliente = Cliente::withTrashed()->updateOrCreate(
                ['sucursal_id' => $sucursal->id, 'nit' => 'TEST-OS-001'],
                [
                    'nombre' => 'Cliente de prueba LKW',
                    'empresa' => 'Empresa de transporte — demostración',
                    'persona_contacto' => 'Responsable de prueba',
                    'celular' => '70000001',
                    'telefono' => '4-4000000',
                    'direccion' => 'Dirección de prueba, Cochabamba',
                    'email' => 'prueba.os@lkw.local',
                    'deleted_at' => null,
                ]
            );
            if ($cliente->trashed()) {
                $cliente->restore();
            }

            $vehiculo = Vehiculo::withTrashed()->updateOrCreate(
                ['sucursal_id' => $sucursal->id, 'placa' => 'PRB-001'],
                [
                    'cliente_id' => $cliente->id,
                    'marca_serie' => 'Constellation',
                    'modelo' => '19-320 TITAN',
                    'anio' => 2021,
                    'motor' => 'Cummins ISC',
                    'color' => 'Blanco',
                    'chasis' => 'TEST-LKW-OS-0001',
                    'kilometraje' => 190658,
                    'numero_empresa' => 'UN-PRUEBA-01',
                    'procedencia' => 'Bolivia',
                    'deleted_at' => null,
                ]
            );
            if ($vehiculo->trashed()) {
                $vehiculo->restore();
            }

            $proformaInicial = Proforma::updateOrCreate(
                ['sucursal_id' => $sucursal->id, 'numero' => 'PF-DEMO-CBB-0001'],
                $this->datosProformaBase(
                    $sucursal,
                    $cliente,
                    $vehiculo,
                    $usuario,
                    $parametro,
                    [
                        'gestion' => (int) now()->format('Y'),
                        'correlativo' => 900001,
                        'estado' => Proforma::ACEPTADA,
                        'etapa_servicio' => 'parte_1',
                        'revision' => 1,
                        'subtotal' => 2524.05,
                        'total' => 2524.05,
                        'costo_interno_repuestos' => 620,
                        'costo_por_ut_snapshot' => 413,
                        'enviada_at' => $momentoAceptacion->copy()->subHour(),
                        'aceptada_at' => $momentoAceptacion,
                        'nota_cliente' => 'Documento de demostración basado en el formato de trabajo de LKW.',
                    ]
                )
            );
            $proformaInicial->items()->delete();
            $proformaInicial->items()->createMany($this->itemsIniciales());
            $proformaInicial->aceptacion()->updateOrCreate(
                ['proforma_id' => $proformaInicial->id],
                [
                    'registrada_por' => $usuario->id,
                    'metodo' => 'registro_manual_pendiente',
                    'referencia' => 'Aceptación de prueba',
                    'observacion' => 'Dato precargado para recorrer el flujo sin llenar el documento.',
                    'aceptada_at' => $momentoAceptacion,
                ]
            );

            $orden = OrdenServicio::updateOrCreate(
                ['sucursal_id' => $sucursal->id, 'numero' => 'OS-PRUEBA-CBB-0001'],
                [
                    'cliente_id' => $cliente->id,
                    'vehiculo_id' => $vehiculo->id,
                    'proforma_inicial_id' => $proformaInicial->id,
                    'creado_por' => $usuario->id,
                    'actualizado_por' => $usuario->id,
                    'gestion' => (int) now()->format('Y'),
                    'correlativo' => 900001,
                    'nombre' => 'Orden de servicio prueba',
                    'es_prueba' => true,
                    'estado' => OrdenServicio::EN_MANTENIMIENTO,
                    'etapa' => 2,
                    'fecha_recepcion' => today(),
                    'hora_recepcion' => '08:30:00',
                    'fecha_estimada_entrega' => today()->addDays(3),
                    'hora_estimada_entrega' => '17:00:00',
                    'cliente_nombre' => $cliente->nombre,
                    'cliente_empresa' => $cliente->empresa,
                    'cliente_nit' => $cliente->nit,
                    'cliente_celular' => $cliente->celular,
                    'cliente_telefono' => $cliente->telefono,
                    'cliente_direccion' => $cliente->direccion,
                    'cliente_email' => $cliente->email,
                    'vehiculo_marca_serie' => $vehiculo->marca_serie,
                    'vehiculo_modelo' => $vehiculo->modelo,
                    'vehiculo_anio' => $vehiculo->anio,
                    'vehiculo_motor' => $vehiculo->motor,
                    'vehiculo_color' => $vehiculo->color,
                    'vehiculo_chasis' => $vehiculo->chasis,
                    'vehiculo_placa' => $vehiculo->placa,
                    'vehiculo_kilometraje' => $vehiculo->kilometraje,
                    'vehiculo_horas' => 6840.5,
                    'implemento_descripcion' => 'Torna mesa',
                    'implemento_marca' => 'Brasil',
                    'implemento_modelo' => 'Implemento de prueba',
                    'implemento_anio' => 2021,
                    'numero_orden_cliente' => 'OC-PRUEBA-001',
                    'codigo_cliente' => 'CLI-DEMO-001',
                    'cantidad_llaves' => 2,
                    'nivel_combustible' => 50,
                    'inventario_recepcion' => [
                        'gata' => true,
                        'llanta_auxilio' => true,
                        'herramientas' => false,
                        'radio' => true,
                        'extintor' => true,
                    ],
                    'observaciones_recepcion' => 'Unidad recibida con marcas de uso normales. Fuga de aceite visible en la zona frontal.',
                    'diagnostico_actual' => 'Se revisa el sistema frontal, retrovisores y componentes neumáticos. Hay una ampliación pendiente de aceptación.',
                    'recomendaciones' => 'Confirmar la proforma adicional antes de intervenir la manguera de salida del turbo.',
                    'indicador_beneficio' => 2.15,
                    'datos_adicionales' => [
                        'indicador_es_simulado' => true,
                        'origen' => 'Datos precargados para demostración',
                    ],
                ]
            );

            $proformaInicial->update([
                'orden_servicio_id' => $orden->id,
                'referencia_os' => $orden->numero,
                'es_prueba' => true,
            ]);

            $proformaAdicional = Proforma::updateOrCreate(
                ['sucursal_id' => $sucursal->id, 'numero' => 'PF-DEMO-CBB-0002'],
                $this->datosProformaBase(
                    $sucursal,
                    $cliente,
                    $vehiculo,
                    $usuario,
                    $parametro,
                    [
                        'gestion' => (int) now()->format('Y'),
                        'correlativo' => 900002,
                        'estado' => Proforma::EN_REVISION,
                        'orden_servicio_id' => $orden->id,
                        'proforma_anterior_id' => $proformaInicial->id,
                        'referencia_os' => $orden->numero,
                        'etapa_servicio' => 'parte_2',
                        'revision' => 2,
                        'subtotal' => 2990.55,
                        'total' => 2990.55,
                        'costo_interno_repuestos' => 800,
                        'costo_por_ut_snapshot' => 413,
                        'enviada_at' => now(),
                        'aceptada_at' => null,
                        'nota_cliente' => 'Ampliación detectada durante la revisión exhaustiva en taller.',
                    ]
                )
            );
            $proformaAdicional->items()->delete();
            $heredados = $proformaInicial->items()
                ->where('decision_cliente', 'aceptado')
                ->orderBy('tipo')
                ->orderBy('posicion')
                ->get()
                ->map(fn ($item) => array_merge($item->only([
                    'tipo', 'posicion', 'descripcion', 'cantidad', 'unidad', 'ut',
                    'codigo_vw', 'codigo_lkw', 'precio_unitario', 'total',
                    'cotizaciones', 'proveedor_elegido', 'costo_compra_unitario',
                    'estado_compra',
                ]), [
                    'item_origen_id' => $item->id,
                    'es_heredado' => true,
                    'decision_cliente' => 'aceptado',
                ]))
                ->all();
            $proformaAdicional->items()->createMany(array_merge($heredados, [
                [
                    'tipo' => 'mano_obra',
                    'posicion' => 3,
                    'descripcion' => 'Cambio de manguera de salida del turbo',
                    'cantidad' => 1,
                    'ut' => 0.5,
                    'precio_unitario' => 413,
                    'total' => 206.50,
                    'es_heredado' => false,
                    'decision_cliente' => 'pendiente',
                ],
                [
                    'tipo' => 'repuesto',
                    'posicion' => 3,
                    'descripcion' => 'Manguera de salida del turbo',
                    'cantidad' => 1,
                    'unidad' => 'pz',
                    'precio_unitario' => 260,
                    'total' => 260,
                    'cotizaciones' => [
                        ['proveedor' => 'Hansa', 'monto' => 190],
                        ['proveedor' => 'Covimor', 'monto' => 180],
                    ],
                    'proveedor_elegido' => 'Covimor',
                    'costo_compra_unitario' => 180,
                    'estado_compra' => 'cotizado',
                    'es_heredado' => false,
                    'decision_cliente' => 'pendiente',
                ],
            ]));
            $proformaAdicional->aceptacion()->delete();
        });

        $this->command?->info(
            'Orden de servicio prueba creada/restablecida en LKW Cochabamba: OS-PRUEBA-CBB-0001'
        );
    }

    protected function datosProformaBase(
        Sucursal $sucursal,
        Cliente $cliente,
        Vehiculo $vehiculo,
        User $usuario,
        ParametroProforma $parametro,
        array $cambios
    ): array {
        return array_merge([
            'cliente_id' => $cliente->id,
            'vehiculo_id' => $vehiculo->id,
            'creado_por' => $usuario->id,
            'actualizado_por' => $usuario->id,
            'fecha' => today(),
            'validez_dias' => 10,
            'cliente_nombre' => $cliente->nombre,
            'cliente_empresa' => $cliente->empresa,
            'cliente_contacto' => $cliente->persona_contacto,
            'cliente_nit' => $cliente->nit,
            'cliente_celular' => $cliente->celular,
            'cliente_telefono' => $cliente->telefono,
            'cliente_direccion' => $cliente->direccion,
            'cliente_email' => $cliente->email,
            'vehiculo_marca_serie' => $vehiculo->marca_serie,
            'vehiculo_modelo' => $vehiculo->modelo,
            'vehiculo_anio' => $vehiculo->anio,
            'vehiculo_motor' => $vehiculo->motor,
            'vehiculo_color' => $vehiculo->color,
            'vehiculo_chasis' => $vehiculo->chasis,
            'vehiculo_placa' => $vehiculo->placa,
            'vehiculo_kilometraje' => $vehiculo->kilometraje,
            'implemento_descripcion' => 'Torna mesa',
            'implemento_marca' => 'Brasil',
            'implemento_modelo' => 'Implemento de prueba',
            'implemento_anio' => 2021,
            'costo_por_ut_snapshot' => $parametro->costo_por_ut,
            'umbral_beneficio_snapshot' => $parametro->umbral_beneficio,
            'descuento' => 0,
            'indicador_beneficio' => null,
            'forma_pago' => 'Contra entrega de la unidad',
            'observaciones_internas' => 'Registro exclusivo de demostración.',
            'es_prueba' => true,
        ], $cambios);
    }

    protected function itemsIniciales(): array
    {
        return [
            [
                'tipo' => 'mano_obra',
                'posicion' => 1,
                'descripcion' => 'Cambio de parachoque frontal',
                'cantidad' => 1,
                'ut' => 1.5,
                'precio_unitario' => 413,
                'total' => 619.50,
                'decision_cliente' => 'aceptado',
            ],
            [
                'tipo' => 'mano_obra',
                'posicion' => 2,
                'descripcion' => 'Reajuste de retrovisores externos',
                'cantidad' => 1,
                'ut' => 0.3,
                'precio_unitario' => 413,
                'total' => 123.90,
                'decision_cliente' => 'aceptado',
            ],
            [
                'tipo' => 'servicio_tercero',
                'posicion' => 1,
                'descripcion' => 'Escaneo y borrado de códigos de falla',
                'cantidad' => 1,
                'unidad' => 'servicio',
                'precio_unitario' => 340,
                'total' => 340,
                'decision_cliente' => 'aceptado',
            ],
            [
                'tipo' => 'insumo_lavado',
                'posicion' => 1,
                'descripcion' => 'Insumos de taller',
                'cantidad' => 1.5,
                'unidad' => 'lote',
                'precio_unitario' => 63.10,
                'total' => 94.65,
                'decision_cliente' => 'aceptado',
            ],
            [
                'tipo' => 'repuesto',
                'posicion' => 1,
                'descripcion' => 'Stop trasero derecho',
                'cantidad' => 1,
                'unidad' => 'pz',
                'precio_unitario' => 946,
                'total' => 946,
                'cotizaciones' => [
                    ['proveedor' => 'Hansa', 'monto' => 430],
                    ['proveedor' => 'Covimor', 'monto' => 420],
                ],
                'proveedor_elegido' => 'Covimor',
                'costo_compra_unitario' => 420,
                'estado_compra' => 'comprar',
                'decision_cliente' => 'aceptado',
            ],
            [
                'tipo' => 'repuesto',
                'posicion' => 2,
                'descripcion' => 'Válvula neumática de drenaje',
                'cantidad' => 1,
                'unidad' => 'pz',
                'precio_unitario' => 400,
                'total' => 400,
                'cotizaciones' => [
                    ['proveedor' => 'Hansa', 'monto' => 205],
                    ['proveedor' => 'Covimor', 'monto' => 200],
                ],
                'proveedor_elegido' => 'Covimor',
                'costo_compra_unitario' => 200,
                'estado_compra' => 'comprar',
                'decision_cliente' => 'aceptado',
            ],
        ];
    }
}
