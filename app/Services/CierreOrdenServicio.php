<?php

namespace App\Services;

use App\Models\OrdenServicio;
use App\Models\OrdenServicioAprobacionRatio;
use App\Models\OrdenServicioCierre;
use App\Models\Proforma;
use App\Models\ProformaItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CierreOrdenServicio
{
    /**
     * @return array{
     *     proforma: ?Proforma,
     *     total: float,
     *     costo: ?float,
     *     indicador: ?float,
     *     umbral: ?float,
     *     costo_minimo_conocido: float,
     *     cumple: bool
     * }
     */
    public function resumenFinanciero(OrdenServicio $orden): array
    {
        $proforma = $orden->proforma_final_id
            ? Proforma::find($orden->proforma_final_id)
            : $this->ultimaProformaAceptada($orden);
        $total = round((float) ($proforma?->total ?? 0), 2);
        $costo = $orden->costo_total_interno !== null
            ? round((float) $orden->costo_total_interno, 2)
            : null;
        $indicador = $costo !== null && $costo > 0
            ? round($total / $costo, 4)
            : null;
        $umbral = $orden->umbral_beneficio_cierre !== null
            ? (float) $orden->umbral_beneficio_cierre
            : ($proforma?->umbral_beneficio_snapshot !== null
                ? (float) $proforma->umbral_beneficio_snapshot
                : null);
        $costoMinimoConocido = $proforma
            ? $this->costoMinimoConocido($proforma)
            : 0.0;

        return [
            'proforma' => $proforma,
            'total' => $total,
            'costo' => $costo,
            'indicador' => $indicador,
            'umbral' => $umbral,
            'costo_minimo_conocido' => $costoMinimoConocido,
            'cumple' => $indicador !== null
                && $umbral !== null
                && $indicador >= $umbral,
        ];
    }

    public function preparar(OrdenServicio $orden, User $actor): OrdenServicio
    {
        return DB::transaction(function () use ($orden, $actor) {
            $bloqueada = OrdenServicio::whereKey($orden->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->exigirEstado(
                $bloqueada,
                [OrdenServicio::EN_MANTENIMIENTO],
                'La OS debe estar en mantenimiento antes de preparar su cierre.'
            );
            $this->validarCamposDeCierre($bloqueada);

            $proformasActivas = Proforma::query()
                ->where('orden_servicio_id', $bloqueada->id)
                ->whereIn('estado', [Proforma::BORRADOR, Proforma::EN_REVISION])
                ->lockForUpdate()
                ->get(['id'])
                ->count();
            if ($proformasActivas > 0) {
                throw ValidationException::withMessages([
                    'proformas' => 'Finaliza, anula o elimina la proforma adicional activa antes de preparar el cierre.',
                ]);
            }

            $proformaFinal = $this->ultimaProformaAceptada($bloqueada, true);
            if (! $proformaFinal) {
                throw ValidationException::withMessages([
                    'proformas' => 'La OS necesita al menos una proforma aceptada.',
                ]);
            }

            $pendientes = $proformaFinal->items()
                ->where('decision_cliente', 'pendiente')
                ->lockForUpdate()
                ->get(['id'])
                ->count();
            if ($pendientes > 0) {
                throw ValidationException::withMessages([
                    'proformas' => 'La proforma final todavía contiene decisiones pendientes del cliente.',
                ]);
            }
            if ($proformaFinal->items()->where('decision_cliente', 'aceptado')->count() === 0) {
                throw ValidationException::withMessages([
                    'proformas' => 'La proforma final no contiene trabajos aceptados.',
                ]);
            }

            $resumen = $this->resumenConProforma($bloqueada, $proformaFinal);
            if ($resumen['total'] <= 0) {
                throw ValidationException::withMessages([
                    'total' => 'El total final aprobado debe ser mayor a cero.',
                ]);
            }
            if ($resumen['costo'] === null || $resumen['costo'] <= 0) {
                throw ValidationException::withMessages([
                    'costo_total_interno' => 'Registra un costo total interno mayor a cero para calcular el indicador.',
                ]);
            }
            if ($resumen['costo_minimo_conocido'] > $resumen['costo'] + 0.005) {
                throw ValidationException::withMessages([
                    'costo_total_interno' => sprintf(
                        'El costo total no puede ser menor a los costos conocidos de los conceptos aceptados (Bs. %.2f).',
                        $resumen['costo_minimo_conocido']
                    ),
                ]);
            }

            $bloqueada->update([
                'proforma_final_id' => $proformaFinal->id,
                'total_final' => $resumen['total'],
                'indicador_beneficio' => $resumen['indicador'],
                'umbral_beneficio_cierre' => $resumen['umbral'],
                'estado' => OrdenServicio::LISTA_CIERRE,
                'etapa' => 3,
                'lista_cierre_at' => now(),
                'lista_cierre_por' => $actor->id,
                'actualizado_por' => $actor->id,
                'lock_version' => $bloqueada->lock_version + 1,
            ]);

            return $bloqueada->fresh();
        });
    }

    public function solicitarExcepcion(
        OrdenServicio $orden,
        User $actor,
        string $motivo
    ): OrdenServicioAprobacionRatio {
        return DB::transaction(function () use ($orden, $actor, $motivo) {
            $bloqueada = OrdenServicio::whereKey($orden->id)
                ->lockForUpdate()
                ->firstOrFail();
            $this->exigirEstado(
                $bloqueada,
                [OrdenServicio::LISTA_CIERRE],
                'La excepción solo se solicita cuando la OS está lista para cierre.'
            );
            $resumen = $this->resumenFinanciero($bloqueada);
            if ($resumen['cumple']) {
                throw ValidationException::withMessages([
                    'indicador' => 'El indicador ya cumple el mínimo y no necesita una excepción.',
                ]);
            }
            if (! $resumen['proforma'] || $resumen['indicador'] === null || $resumen['umbral'] === null) {
                throw ValidationException::withMessages([
                    'indicador' => 'No hay datos financieros completos para solicitar la excepción.',
                ]);
            }

            $existente = OrdenServicioAprobacionRatio::query()
                ->where('orden_servicio_id', $bloqueada->id)
                ->where('estado', OrdenServicioAprobacionRatio::PENDIENTE)
                ->lockForUpdate()
                ->latest('id')
                ->first();
            if ($existente) {
                return $existente;
            }
            $rechazadaSinCambios = OrdenServicioAprobacionRatio::query()
                ->where('orden_servicio_id', $bloqueada->id)
                ->where('proforma_final_id', $resumen['proforma']->id)
                ->where('estado', OrdenServicioAprobacionRatio::RECHAZADA)
                ->lockForUpdate()
                ->latest('id')
                ->get()
                ->first(fn (OrdenServicioAprobacionRatio $solicitud) => $this->aprobacionCoincide(
                    $solicitud,
                    $resumen
                ));
            if ($rechazadaSinCambios) {
                throw ValidationException::withMessages([
                    'indicador' => 'La Gerencia ya rechazó esta misma condición. Vuelve la OS a mantenimiento y corrige los datos antes de solicitar otra evaluación.',
                ]);
            }

            return OrdenServicioAprobacionRatio::create([
                'orden_servicio_id' => $bloqueada->id,
                'proforma_final_id' => $resumen['proforma']->id,
                'solicitada_por' => $actor->id,
                'total_final' => $resumen['total'],
                'costo_total_interno' => $resumen['costo'],
                'indicador_beneficio' => $resumen['indicador'],
                'umbral_beneficio' => $resumen['umbral'],
                'motivo' => $motivo,
                'estado' => OrdenServicioAprobacionRatio::PENDIENTE,
            ]);
        });
    }

    public function resolverExcepcion(
        OrdenServicioAprobacionRatio $aprobacion,
        User $actor,
        string $decision,
        ?string $observacion
    ): OrdenServicioAprobacionRatio {
        return DB::transaction(function () use ($aprobacion, $actor, $decision, $observacion) {
            $orden = OrdenServicio::whereKey($aprobacion->orden_servicio_id)
                ->lockForUpdate()
                ->firstOrFail();
            $bloqueada = OrdenServicioAprobacionRatio::whereKey($aprobacion->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->exigirEstado(
                $orden,
                [OrdenServicio::LISTA_CIERRE],
                'La solicitud ya no pertenece a un cierre activo.'
            );
            if ($bloqueada->estado !== OrdenServicioAprobacionRatio::PENDIENTE) {
                throw ValidationException::withMessages([
                    'decision' => 'La solicitud ya fue resuelta.',
                ]);
            }
            if ((int) $bloqueada->solicitada_por === (int) $actor->id) {
                throw ValidationException::withMessages([
                    'decision' => 'La misma persona que solicita una excepción no puede aprobarla.',
                ]);
            }

            $bloqueada->update([
                'estado' => $decision,
                'resuelta_por' => $actor->id,
                'resuelta_at' => now(),
                'observacion_resolucion' => $observacion,
            ]);

            return $bloqueada->fresh();
        });
    }

    public function cerrar(OrdenServicio $orden, User $actor): OrdenServicioCierre
    {
        return DB::transaction(function () use ($orden, $actor) {
            $bloqueada = OrdenServicio::whereKey($orden->id)
                ->lockForUpdate()
                ->firstOrFail();
            $this->exigirEstado(
                $bloqueada,
                [OrdenServicio::LISTA_CIERRE],
                'La OS todavía no está lista para cerrar.'
            );

            $proforma = Proforma::with(['items', 'aceptacion'])
                ->whereKey($bloqueada->proforma_final_id)
                ->lockForUpdate()
                ->firstOrFail();
            if ($proforma->estado !== Proforma::ACEPTADA) {
                throw ValidationException::withMessages([
                    'proformas' => 'La proforma final dejó de estar aceptada.',
                ]);
            }

            $resumen = $this->resumenConProforma($bloqueada, $proforma);
            $aprobacion = null;
            if (! $resumen['cumple']) {
                $aprobacion = OrdenServicioAprobacionRatio::query()
                    ->where('orden_servicio_id', $bloqueada->id)
                    ->where('proforma_final_id', $proforma->id)
                    ->where('estado', OrdenServicioAprobacionRatio::APROBADA)
                    ->lockForUpdate()
                    ->latest('id')
                    ->first();
                if (! $aprobacion || ! $this->aprobacionCoincide($aprobacion, $resumen)) {
                    throw ValidationException::withMessages([
                        'indicador' => 'El indicador está por debajo del mínimo y requiere aprobación vigente del Gerente General.',
                    ]);
                }
            }

            $version = (int) OrdenServicioCierre::where('orden_servicio_id', $bloqueada->id)
                ->max('version') + 1;
            $momento = now();
            $snapshot = $this->construirSnapshot($bloqueada, $proforma, $actor, $version, $momento);
            $json = json_encode(
                $snapshot,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            );

            $cierre = OrdenServicioCierre::create([
                'orden_servicio_id' => $bloqueada->id,
                'version' => $version,
                'proforma_final_id' => $proforma->id,
                'cerrada_por' => $actor->id,
                'aprobacion_ratio_id' => $aprobacion?->id,
                'total_final' => $resumen['total'],
                'costo_total_interno' => $resumen['costo'],
                'indicador_beneficio' => $resumen['indicador'],
                'umbral_beneficio' => $resumen['umbral'],
                'documento_snapshot' => $snapshot,
                'documento_hash' => hash('sha256', $json),
                'cerrada_at' => $momento,
            ]);

            $bloqueada->update([
                'estado' => OrdenServicio::CERRADA,
                'etapa' => 3,
                'cerrada_at' => $momento,
                'cerrada_por' => $actor->id,
                'actualizado_por' => $actor->id,
                'lock_version' => $bloqueada->lock_version + 1,
            ]);

            return $cierre;
        });
    }

    public function devolverAMantenimiento(
        OrdenServicio $orden,
        User $actor,
        string $motivo
    ): OrdenServicio {
        return DB::transaction(function () use ($orden, $actor, $motivo) {
            $bloqueada = OrdenServicio::whereKey($orden->id)
                ->lockForUpdate()
                ->firstOrFail();
            $this->exigirEstado(
                $bloqueada,
                [OrdenServicio::LISTA_CIERRE, OrdenServicio::CERRADA],
                'Esta OS no está en una etapa que permita volver a mantenimiento.'
            );

            if ($bloqueada->estado === OrdenServicio::CERRADA) {
                $cierre = OrdenServicioCierre::where('orden_servicio_id', $bloqueada->id)
                    ->whereNull('reabierta_at')
                    ->latest('version')
                    ->lockForUpdate()
                    ->firstOrFail();
                $cierre->update([
                    'reabierta_at' => now(),
                    'reabierta_por' => $actor->id,
                    'motivo_reapertura' => $motivo,
                ]);
            }

            $this->invalidarAprobaciones($bloqueada, $actor);
            $bloqueada->update([
                'estado' => OrdenServicio::EN_MANTENIMIENTO,
                'etapa' => 2,
                'proforma_final_id' => null,
                'total_final' => null,
                'indicador_beneficio' => null,
                'umbral_beneficio_cierre' => null,
                'lista_cierre_at' => null,
                'lista_cierre_por' => null,
                'cerrada_at' => null,
                'cerrada_por' => null,
                'fecha_entrega_real' => null,
                'hora_entrega_real' => null,
                'vehiculo_kilometraje_salida' => null,
                'vehiculo_horas_salida' => null,
                'tecnico_asignado' => null,
                'conformidad_cliente' => false,
                'conformidad_cliente_at' => null,
                'actualizado_por' => $actor->id,
                'lock_version' => $bloqueada->lock_version + 1,
            ]);

            return $bloqueada->fresh();
        });
    }

    protected function ultimaProformaAceptada(
        OrdenServicio $orden,
        bool $bloquear = false
    ): ?Proforma {
        $query = Proforma::query()
            ->where('orden_servicio_id', $orden->id)
            ->where('estado', Proforma::ACEPTADA)
            ->orderByDesc('revision')
            ->orderByDesc('id');

        if ($bloquear) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    protected function resumenConProforma(OrdenServicio $orden, Proforma $proforma): array
    {
        $total = round((float) $proforma->total, 2);
        $costo = $orden->costo_total_interno !== null
            ? round((float) $orden->costo_total_interno, 2)
            : null;
        $indicador = $costo !== null && $costo > 0
            ? round($total / $costo, 4)
            : null;
        $umbral = $orden->umbral_beneficio_cierre !== null
            ? (float) $orden->umbral_beneficio_cierre
            : (float) $proforma->umbral_beneficio_snapshot;
        $costoMinimoConocido = $this->costoMinimoConocido($proforma);

        return [
            'proforma' => $proforma,
            'total' => $total,
            'costo' => $costo,
            'indicador' => $indicador,
            'umbral' => $umbral,
            'costo_minimo_conocido' => $costoMinimoConocido,
            'cumple' => $indicador !== null && $indicador >= $umbral,
        ];
    }

    protected function validarCamposDeCierre(OrdenServicio $orden): void
    {
        $errores = [];
        if (! $orden->fecha_recepcion) {
            $errores['fecha_recepcion'] = 'Registra la fecha real de recepción.';
        }
        if (trim((string) $orden->cliente_nombre) === '') {
            $errores['cliente_nombre'] = 'Registra el nombre del cliente o contacto.';
        }
        if (
            trim((string) $orden->vehiculo_placa) === ''
            && trim((string) $orden->vehiculo_chasis) === ''
        ) {
            $errores['vehiculo_placa'] = 'Registra la placa o el chasis del camión.';
        }
        if (
            trim((string) $orden->diagnostico_actual) === ''
            || str_contains(
                mb_strtolower((string) $orden->diagnostico_actual),
                'pendiente de revisión'
            )
        ) {
            $errores['diagnostico_actual'] = 'Registra el diagnóstico o resumen final del trabajo.';
        }
        if (trim((string) $orden->jefe_taller_responsable) === '') {
            $errores['jefe_taller_responsable'] = 'Registra al Jefe de Taller responsable.';
        }
        foreach ([
            'antecedentes_servicio' => 'los antecedentes',
            'acciones_realizadas' => 'las acciones realizadas',
            'conclusiones_servicio' => 'las conclusiones',
            'recomendaciones' => 'las recomendaciones',
            'repuestos_utilizados' => 'los repuestos usados o entregados',
        ] as $campo => $etiqueta) {
            if (trim((string) $orden->{$campo}) === '') {
                $errores[$campo] = "Completa {$etiqueta} del informe técnico. Si no aplica, registra No corresponde.";
            }
        }
        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }
    }

    protected function exigirEstado(
        OrdenServicio $orden,
        array $permitidos,
        string $mensaje
    ): void {
        if (! in_array($orden->estado, $permitidos, true)) {
            throw ValidationException::withMessages(['estado' => $mensaje]);
        }
    }

    protected function aprobacionCoincide(
        OrdenServicioAprobacionRatio $aprobacion,
        array $resumen
    ): bool {
        return abs((float) $aprobacion->total_final - $resumen['total']) < 0.005
            && abs((float) $aprobacion->costo_total_interno - $resumen['costo']) < 0.005
            && abs((float) $aprobacion->indicador_beneficio - $resumen['indicador']) < 0.00005
            && abs((float) $aprobacion->umbral_beneficio - $resumen['umbral']) < 0.00005;
    }

    protected function costoMinimoConocido(Proforma $proforma): float
    {
        $items = $proforma->relationLoaded('items')
            ? $proforma->items
            : $proforma->items()->get();

        return round((float) $items
            ->where('tipo', '!=', 'mano_obra')
            ->where('decision_cliente', 'aceptado')
            ->sum(fn (ProformaItem $item) => (float) $item->cantidad
                * (float) ($item->costo_compra_unitario ?? 0)), 2);
    }

    protected function invalidarAprobaciones(OrdenServicio $orden, User $actor): void
    {
        OrdenServicioAprobacionRatio::query()
            ->where('orden_servicio_id', $orden->id)
            ->whereIn('estado', [
                OrdenServicioAprobacionRatio::PENDIENTE,
                OrdenServicioAprobacionRatio::APROBADA,
            ])
            ->lockForUpdate()
            ->update([
                'estado' => OrdenServicioAprobacionRatio::INVALIDADA,
                'resuelta_por' => $actor->id,
                'resuelta_at' => now(),
                'observacion_resolucion' => 'Invalidada al volver la OS a mantenimiento.',
                'updated_at' => now(),
            ]);
    }

    protected function construirSnapshot(
        OrdenServicio $orden,
        Proforma $proforma,
        User $actor,
        int $version,
        mixed $momento
    ): array {
        $orden->loadMissing([
            'sucursal',
            'checklist',
            'trabajosCorrectivos',
            'serviciosRecomendados',
            'marcasDano',
            'evidencias',
            'registrosUtDiarios',
        ]);
        $proforma->loadMissing(['items', 'aceptacion']);

        // El inventario sale del modelo: así una OS antigua conserva en su
        // documento final exactamente el catálogo con el que se registró.
        $inventario = $orden->inventarioParaMostrar();

        // Bloques de casillas del formulario, con la etiqueta vigente al
        // guardarlos. Solo se incluyen los marcados.
        $checklist = [];
        foreach ((array) config('orden_servicio.checklist_categorias', []) as $categoria => $definicion) {
            if ($categoria === 'inventario') {
                continue; // ya va aparte, en recepción
            }
            $filas = $orden->checklist
                ->where('categoria', $categoria)
                ->map(fn ($r) => [
                    'clave' => $r->item_clave,
                    'etiqueta' => $r->item_etiqueta,
                    'valor' => $r->valor,
                ])->values()->all();
            if ($filas !== []) {
                $checklist[$categoria] = [
                    'titulo' => $definicion[0] ?? $categoria,
                    'items' => $filas,
                ];
            }
        }
        $items = $proforma->items
            ->where('decision_cliente', 'aceptado')
            ->sortBy(fn (ProformaItem $item) => sprintf(
                '%s-%08d-%08d',
                $item->tipo,
                (int) $item->posicion,
                (int) $item->id
            ))
            ->map(fn (ProformaItem $item) => [
                'tipo' => $item->tipo,
                'posicion' => $item->posicion,
                'descripcion' => $item->descripcion,
                'cantidad' => (float) $item->cantidad,
                'unidad' => $item->unidad,
                'ut' => $item->ut !== null ? (float) $item->ut : null,
                'codigo_vw' => $item->codigo_vw,
                'codigo_lkw' => $item->codigo_lkw,
                'precio_unitario' => (float) $item->precio_unitario,
                'total' => (float) $item->total,
            ])->values()->all();

        return [
            'version' => $version,
            'orden' => [
                'numero' => $orden->numero,
                'nombre' => $orden->nombre,
                'sucursal' => $orden->sucursal->nombre,
                'sucursal_codigo' => $orden->sucursal->codigo,
                'fecha_recepcion' => $orden->fecha_recepcion?->format('Y-m-d'),
                'hora_recepcion' => $orden->hora_recepcion,
                'fecha_ingreso_coordinada' => $orden->fecha_ingreso_coordinada?->format('Y-m-d'),
                'hora_ingreso_coordinada' => $orden->hora_ingreso_coordinada,
                'forma_contacto_cliente' => $orden->forma_contacto_cliente,
                'numero_orden_cliente' => $orden->numero_orden_cliente,
                'codigo_cliente' => $orden->codigo_cliente,
            ],
            'cliente' => [
                'nombre' => $orden->cliente_nombre,
                'contacto' => $orden->cliente_contacto,
                'empresa' => $orden->cliente_empresa,
                'nit' => $orden->cliente_nit,
                'celular' => $orden->cliente_celular,
                'telefono' => $orden->cliente_telefono,
                'direccion' => $orden->cliente_direccion,
                'email' => $orden->cliente_email,
            ],
            'vehiculo' => [
                'marca_serie' => $orden->vehiculo_marca_serie,
                'modelo' => $orden->vehiculo_modelo,
                'anio' => $orden->vehiculo_anio,
                'motor' => $orden->vehiculo_motor,
                'color' => $orden->vehiculo_color,
                'chasis' => $orden->vehiculo_chasis,
                'placa' => $orden->vehiculo_placa,
                'kilometraje' => $orden->vehiculo_kilometraje,
                'horas' => $orden->vehiculo_horas,
                'cilindrada_cc' => $orden->vehiculo_cilindrada_cc,
                'numero_empresa' => $orden->vehiculo_numero_empresa,
                'procedencia' => $orden->vehiculo_procedencia,
            ],
            'implemento' => [
                'descripcion' => $orden->implemento_descripcion,
                'marca' => $orden->implemento_marca,
                'modelo' => $orden->implemento_modelo,
                'anio' => $orden->implemento_anio,
                'color' => $orden->implemento_color,
                'numero_empresa' => $orden->implemento_numero_empresa,
                'procedencia' => $orden->implemento_procedencia,
                'chasis' => $orden->implemento_chasis,
            ],
            'recepcion' => [
                'cantidad_llaves' => $orden->cantidad_llaves,
                'nivel_combustible' => $orden->nivel_combustible,
                'inventario' => $inventario,
                'observaciones' => $orden->observaciones_recepcion,
            ],
            'servicio' => [
                'antecedentes' => $orden->antecedentes_servicio,
                'diagnostico' => $orden->diagnostico_actual,
                'acciones' => $orden->acciones_realizadas,
                'conclusiones' => $orden->conclusiones_servicio,
                'repuestos_utilizados' => $orden->repuestos_utilizados,
                'recomendaciones' => $orden->recomendaciones,
                'items' => $items,
                'registros_ut_diarios' => $orden->registrosUtDiarios
                    ->map(fn ($registro) => [
                        'fecha' => $registro->fecha->format('Y-m-d'),
                        'tecnico_nombre' => $registro->tecnico_nombre,
                        'ut' => (float) $registro->ut,
                        'observacion' => $registro->observacion,
                    ])->values()->all(),
                // Bloques del formulario impreso: quedan dentro de la copia
                // inalterable, igual que el resto del documento.
                'bloques' => $checklist,
                'trabajos_correctivos' => $orden->trabajosCorrectivos
                    ->map(fn ($t) => ['orden' => $t->orden, 'descripcion' => $t->descripcion])
                    ->values()->all(),
                'servicios_recomendados' => $orden->serviciosRecomendados
                    ->map(fn ($r) => [
                        'orden' => $r->orden,
                        'descripcion' => $r->descripcion,
                        'kilometraje' => $r->kilometraje,
                        'horas' => $r->horas !== null ? (float) $r->horas : null,
                    ])->values()->all(),
                // Estado físico registrado en la recepción. Las marcas van con
                // su posición para poder redibujar el diagrama tal cual quedó;
                // de las fotografías se guarda la referencia, no la imagen.
                'marcas_dano' => $orden->marcasDano
                    ->map(fn ($m) => [
                        'orden' => $m->orden,
                        'vista' => $m->vista,
                        'vista_etiqueta' => $m->vistaEtiqueta(),
                        'pos_x' => (float) $m->pos_x,
                        'pos_y' => (float) $m->pos_y,
                        'tipo' => $m->tipo,
                        'tipo_etiqueta' => $m->tipo_etiqueta,
                        'observacion' => $m->observacion,
                    ])->values()->all(),
                'evidencias' => $orden->evidencias
                    ->map(fn ($e) => [
                        'orden' => $e->orden,
                        'disco' => $e->disco,
                        'ruta' => $e->ruta,
                        'ruta_miniatura' => $e->ruta_miniatura,
                        'nombre_original' => $e->nombre_original,
                        'mime' => $e->mime,
                        'tamano_bytes' => (int) $e->tamano_bytes,
                        'descripcion' => $e->descripcion,
                    ])->values()->all(),
            ],
            'proforma_final' => [
                'numero' => $proforma->numero,
                'fecha' => $proforma->fecha?->format('Y-m-d'),
                'descuento' => (float) $proforma->descuento,
                'total' => (float) $proforma->total,
                'forma_pago' => $proforma->forma_pago,
                'nota_cliente' => $proforma->nota_cliente,
                'aceptada_at' => $proforma->aceptada_at?->toIso8601String(),
                'referencia_aceptacion' => $proforma->aceptacion?->referencia,
            ],
            'entrega' => [
                'fecha_real' => $orden->fecha_entrega_real?->format('Y-m-d'),
                'hora_real' => $orden->hora_entrega_real,
                'kilometraje_salida' => $orden->vehiculo_kilometraje_salida,
                'horas_salida' => $orden->vehiculo_horas_salida,
                'jefe_taller' => $orden->jefe_taller_responsable,
                'tecnico' => $orden->tecnico_asignado,
                'conformidad_cliente' => (bool) $orden->conformidad_cliente,
                'conformidad_cliente_at' => $orden->conformidad_cliente_at?->toIso8601String(),
            ],
            'cierre' => [
                'estado' => 'Lista para facturación',
                'cerrada_at' => $momento->toIso8601String(),
                'cerrada_por' => $actor->name,
            ],
        ];
    }
}
