<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\OrdenServicio;
use App\Models\OrdenServicioAprobacionRatio;
use App\Models\OsChecklistRespuesta;
use App\Models\OsMarcaDano;
use App\Models\Proforma;
use App\Models\Sucursal;
use App\Services\CierreOrdenServicio;
use App\Services\MiniaturaImagen;
use App\Services\RegistroAuditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrdenServicioController extends Controller
{
    public function __construct(protected CierreOrdenServicio $cierre) {}

    public function create(): mixed
    {
        return app(ProformaController::class)->create();
    }

    public function store(Request $request): RedirectResponse
    {
        return app(ProformaController::class)->store($request);
    }

    public function index(Request $request): mixed
    {
        $sucursalId = $this->sucursalActiva();
        $estados = [
            OrdenServicio::ABIERTA,
            OrdenServicio::EN_MANTENIMIENTO,
            OrdenServicio::LISTA_CIERRE,
            OrdenServicio::CERRADA,
            OrdenServicio::ANULADA,
        ];

        $ordenes = OrdenServicio::query()
            ->with(['proformaInicial', 'creador'])
            ->whereIn('sucursal_id', $request->user()->sucursalesFiltro())
            ->when($request->filled('q'), function ($query) use ($request) {
                $termino = '%'.trim((string) $request->q).'%';
                $query->where(function ($q) use ($termino) {
                    $q->where('numero', 'like', $termino)
                        ->orWhere('nombre', 'like', $termino)
                        ->orWhere('cliente_nombre', 'like', $termino)
                        ->orWhere('cliente_empresa', 'like', $termino)
                        ->orWhere('vehiculo_placa', 'like', $termino)
                        ->orWhere('vehiculo_chasis', 'like', $termino);
                });
            })
            ->when(
                $request->filled('estado') && in_array($request->estado, $estados, true),
                fn ($query) => $query->where('estado', $request->estado)
            )
            ->latest('fecha_recepcion')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('ordenes-servicio.index', [
            'ordenes' => $ordenes,
            'sucursal' => Sucursal::find($sucursalId),
            'estados' => $estados,
        ]);
    }

    public function show(OrdenServicio $ordenServicio): mixed
    {
        $orden = $this->deSucursal($ordenServicio)->load([
            'sucursal',
            'creador',
            'proformaInicial',
            'proformaFinal',
            'proformas.items',
            'proformas.aceptacion.registradaPor',
            'aprobacionesRatio.solicitante',
            'aprobacionesRatio.resolutor',
            'cierres.responsableCierre',
            'checklist',
            'trabajosCorrectivos',
            'serviciosRecomendados',
            'marcasDano',
            'evidencias',
        ]);

        $aprobadas = $orden->proformas
            ->where('estado', Proforma::ACEPTADA)
            ->sortByDesc(fn (Proforma $proforma) => sprintf(
                '%08d-%08d',
                (int) $proforma->revision,
                (int) $proforma->id
            ));
        $ultimaAceptada = $aprobadas->first();
        $proformaActiva = $orden->proformas
            ->where('etapa_servicio', 'parte_2')
            ->whereIn('estado', [Proforma::BORRADOR, Proforma::EN_REVISION])
            ->sortByDesc(fn (Proforma $proforma) => sprintf(
                '%08d-%08d',
                (int) $proforma->revision,
                (int) $proforma->id
            ))
            ->first();
        $totalPendiente = $proformaActiva
            ? (float) $proformaActiva->items
                ->where('es_heredado', false)
                ->where('decision_cliente', 'pendiente')
                ->sum(fn ($item) => (float) $item->total)
            : 0.0;
        $resumenCierre = $this->cierre->resumenFinanciero($orden);
        $aprobacionPendiente = $orden->aprobacionesRatio
            ->firstWhere('estado', OrdenServicioAprobacionRatio::PENDIENTE);
        $aprobacionAprobada = $orden->aprobacionesRatio
            ->firstWhere('estado', OrdenServicioAprobacionRatio::APROBADA);

        return view('ordenes-servicio.show', [
            'orden' => $orden,
            'proformasAprobadas' => $aprobadas,
            'proformasPendientes' => $proformaActiva ? collect([$proformaActiva]) : collect(),
            'ultimaAceptada' => $ultimaAceptada,
            'proformaActiva' => $proformaActiva,
            // Las revisiones de Parte 2 son acumulativas: el total vigente es
            // el de la última aceptada, nunca la suma de todos los documentos.
            'totalAprobado' => (float) ($ultimaAceptada?->total ?? 0),
            'totalPendiente' => $totalPendiente,
            'resumenCierre' => $resumenCierre,
            'aprobacionPendiente' => $aprobacionPendiente,
            'aprobacionAprobada' => $aprobacionAprobada,
            'ultimoCierre' => $orden->cierres->first(),
            'inventarioDefinido' => config('orden_servicio.inventario_recepcion', []),
            'catalogos' => config('orden_servicio'),
            'formasContacto' => config('orden_servicio.formas_contacto', []),
        ]);
    }

    public function edit(OrdenServicio $ordenServicio): mixed
    {
        $orden = $this->deSucursal($ordenServicio);
        if (! $orden->admiteEdicion()) {
            return redirect()->route('ordenes-servicio.show', $orden)
                ->with('info', 'La OS debe volver a mantenimiento antes de editarse.');
        }

        $orden->load([
            'checklist', 'trabajosCorrectivos', 'serviciosRecomendados',
            'marcasDano', 'evidencias',
        ]);

        return view('ordenes-servicio.edit', [
            'orden' => $orden,
            'inventarioDefinido' => config('orden_servicio.inventario_recepcion', []),
            'formasContacto' => config('orden_servicio.formas_contacto', []),
            'catalogos' => config('orden_servicio'),
            'resumenCierre' => $this->cierre->resumenFinanciero($orden),
        ]);
    }

    public function update(Request $request, OrdenServicio $ordenServicio): RedirectResponse
    {
        $ordenServicio = $this->deSucursal($ordenServicio);
        $datos = $this->validarEdicion($request, $ordenServicio);
        $datos['inventario_recepcion'] = collect(
            config('orden_servicio.inventario_recepcion', [])
        )->mapWithKeys(fn ($etiqueta, $clave) => [
            $clave => (bool) data_get($datos, "inventario_recepcion.{$clave}", false),
        ])->all();
        $datos['conformidad_cliente'] = (bool) ($datos['conformidad_cliente'] ?? false);

        // Los archivos se escriben dentro de la transacción, pero el disco no
        // sabe de rollback: si algo falla hay que borrar a mano lo escrito.
        $rutasEscritas = [];
        // Las fotos que se quitan se borran del disco solo tras confirmar, para
        // no perder el archivo si la transacción se deshace.
        $archivosADescartar = [];

        try {
            DB::transaction(function () use ($request, $ordenServicio, $datos, &$rutasEscritas, &$archivosADescartar) {
                $bloqueada = OrdenServicio::whereKey($ordenServicio->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                abort_unless((int) $bloqueada->sucursal_id === $this->sucursalActiva(), 404);
                if (! $bloqueada->admiteEdicion()) {
                    throw ValidationException::withMessages([
                        'estado' => 'La OS cambió de estado y ya no admite edición.',
                    ]);
                }
                if ((int) $datos['lock_version'] !== (int) $bloqueada->lock_version) {
                    throw ValidationException::withMessages([
                        'lock_version' => 'Otra persona modificó la OS. Recarga la página antes de volver a guardar.',
                    ]);
                }

                $antes = $bloqueada->only($this->camposEditables());
                $actualizacion = collect($datos)->only($this->camposEditables())->all();
                $actualizacion['actualizado_por'] = $request->user()->id;
                $actualizacion['lock_version'] = $bloqueada->lock_version + 1;
                $actualizacion['conformidad_cliente_at'] = $datos['conformidad_cliente']
                    ? ($bloqueada->conformidad_cliente_at ?? now())
                    : null;
                $bloqueada->update($actualizacion);
                $this->guardarBloquesOperativos($bloqueada, $datos);
                $this->guardarEstadoFisico($bloqueada, $datos, $request, $rutasEscritas, $archivosADescartar);

                $resumen = $this->cierre->resumenFinanciero($bloqueada->fresh());
                $bloqueada->update([
                    'total_final' => $resumen['total'] > 0 ? $resumen['total'] : null,
                    'indicador_beneficio' => $resumen['indicador'],
                ]);

                RegistroAuditoria::registrar(Auditoria::ORDEN_SERVICIO_EDITADA, [
                    'modulo' => 'ordenes_servicio',
                    'descripcion' => "Orden de Servicio {$bloqueada->numero} actualizada.",
                    'datos_antes' => $antes,
                    'datos_despues' => $bloqueada->fresh()->only($this->camposEditables()),
                ]);
            });
        } catch (\Throwable $e) {
            foreach ($rutasEscritas as [$disco, $ruta]) {
                rescue(fn () => Storage::disk($disco)->delete($ruta), report: false);
            }
            throw $e;
        }

        foreach ($archivosADescartar as [$disco, $ruta]) {
            if (! $this->archivoPerteneceACierre($ordenServicio, $disco, $ruta)) {
                rescue(fn () => Storage::disk($disco)->delete($ruta), report: false);
            }
        }

        return redirect()->route('ordenes-servicio.show', $ordenServicio)
            ->with('success', 'Datos de la Orden de Servicio guardados.');
    }

    protected function archivoPerteneceACierre(OrdenServicio $orden, string $disco, string $ruta): bool
    {
        foreach ($orden->cierres()->select('documento_snapshot')->cursor() as $cierre) {
            foreach ((array) data_get($cierre->documento_snapshot, 'servicio.evidencias', []) as $foto) {
                if (is_array($foto)
                    && ($foto['disco'] ?? 'evidencias') === $disco
                    && in_array($ruta, [$foto['ruta'] ?? null, $foto['ruta_miniatura'] ?? null], true)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function storeDesdeProforma(Request $request, Proforma $proforma): RedirectResponse
    {
        $proforma = $this->proformaDeSucursal($proforma);
        abort_unless(
            $proforma->estado === Proforma::ACEPTADA
            && ! $proforma->esParteDos(),
            422,
            'La Orden de Servicio solo se abre después de aceptar la proforma final de la parte 1.'
        );

        if ($proforma->orden_servicio_id) {
            return redirect()->route('ordenes-servicio.show', $proforma->orden_servicio_id)
                ->with('info', 'Esta proforma ya tiene una Orden de Servicio.');
        }

        $orden = DB::transaction(function () use ($request, $proforma) {
            $bloqueada = Proforma::whereKey($proforma->id)->lockForUpdate()->firstOrFail();
            abort_unless(
                (int) $bloqueada->sucursal_id === $this->sucursalActiva()
                && $bloqueada->estado === Proforma::ACEPTADA
                && ! $bloqueada->esParteDos(),
                409,
                'La proforma cambió de estado.'
            );

            if ($bloqueada->orden_servicio_id) {
                return OrdenServicio::findOrFail($bloqueada->orden_servicio_id);
            }

            $sucursal = Sucursal::whereKey($bloqueada->sucursal_id)->lockForUpdate()->firstOrFail();
            $gestion = (int) now()->format('Y');
            $correlativo = (int) OrdenServicio::deSucursal($sucursal->id)
                ->where('gestion', $gestion)
                ->where('es_prueba', false)
                ->max('correlativo') + 1;
            $numero = sprintf('OS-%s-%d-%04d', $sucursal->codigo, $gestion, $correlativo);

            $orden = OrdenServicio::create([
                'sucursal_id' => $sucursal->id,
                'cliente_id' => $bloqueada->cliente_id,
                'vehiculo_id' => $bloqueada->vehiculo_id,
                'proforma_inicial_id' => $bloqueada->id,
                'creado_por' => $request->user()->id,
                'actualizado_por' => $request->user()->id,
                'gestion' => $gestion,
                'correlativo' => $correlativo,
                'numero' => $numero,
                'estado' => OrdenServicio::ABIERTA,
                'etapa' => 2,
                'fecha_recepcion' => today(),
                'hora_recepcion' => now()->format('H:i:s'),
                'cliente_nombre' => $bloqueada->cliente_nombre,
                'cliente_contacto' => $bloqueada->cliente_contacto,
                'cliente_empresa' => $bloqueada->cliente_empresa,
                'cliente_nit' => $bloqueada->cliente_nit,
                'cliente_celular' => $bloqueada->cliente_celular,
                'cliente_telefono' => $bloqueada->cliente_telefono,
                'cliente_direccion' => $bloqueada->cliente_direccion,
                'cliente_email' => $bloqueada->cliente_email,
                'vehiculo_marca_serie' => $bloqueada->vehiculo_marca_serie,
                'vehiculo_modelo' => $bloqueada->vehiculo_modelo,
                'vehiculo_anio' => $bloqueada->vehiculo_anio,
                'vehiculo_motor' => $bloqueada->vehiculo_motor,
                'vehiculo_color' => $bloqueada->vehiculo_color,
                'vehiculo_chasis' => $bloqueada->vehiculo_chasis,
                'vehiculo_placa' => $bloqueada->vehiculo_placa,
                'vehiculo_kilometraje' => $bloqueada->vehiculo_kilometraje,
                'implemento_descripcion' => $bloqueada->implemento_descripcion,
                'implemento_marca' => $bloqueada->implemento_marca,
                'implemento_modelo' => $bloqueada->implemento_modelo,
                'implemento_anio' => $bloqueada->implemento_anio,
                'cantidad_llaves' => 1,
                'diagnostico_actual' => 'Pendiente de revisión exhaustiva en taller.',
                'jefe_taller_responsable' => $request->user()->name,
            ]);

            $bloqueada->update([
                'orden_servicio_id' => $orden->id,
                'referencia_os' => $orden->numero,
                'etapa_servicio' => 'parte_1',
                'revision' => 1,
                'actualizado_por' => $request->user()->id,
            ]);

            RegistroAuditoria::registrar(Auditoria::ORDEN_SERVICIO_CREADA, [
                'modulo' => 'ordenes_servicio',
                'descripcion' => "Orden de Servicio {$orden->numero} abierta desde {$bloqueada->numero}.",
                'datos_despues' => [
                    'numero' => $orden->numero,
                    'proforma_inicial' => $bloqueada->numero,
                    'cliente' => $orden->cliente_nombre,
                    'placa' => $orden->vehiculo_placa,
                ],
            ]);

            return $orden;
        });

        return redirect()->route('ordenes-servicio.show', $orden)
            ->with('success', 'Orden de Servicio abierta. Comienza la parte 2 del proceso.');
    }

    protected function deSucursal(OrdenServicio $orden): OrdenServicio
    {
        abort_unless(auth()->user()->puedeConsultarSucursal((int) $orden->sucursal_id), 404);

        return $orden;
    }

    protected function proformaDeSucursal(Proforma $proforma): Proforma
    {
        abort_unless((int) $proforma->sucursal_id === $this->sucursalActiva(), 404);

        return $proforma;
    }

    protected function sucursalActiva(): int
    {
        return (int) session('sucursal_activa_id');
    }

    protected function validarEdicion(Request $request, OrdenServicio $orden): array
    {
        $anioMaximo = (int) date('Y') + 2;

        return $request->validate([
            'lock_version' => ['required', 'integer', 'min:0'],
            'nombre' => ['nullable', 'string', 'max:180'],
            'forma_contacto_cliente' => [
                'nullable',
                Rule::in(array_keys(config('orden_servicio.formas_contacto', []))),
            ],
            'fecha_ingreso_coordinada' => ['nullable', 'date'],
            'hora_ingreso_coordinada' => ['nullable', 'date_format:H:i'],
            'fecha_recepcion' => [Rule::requiredIf((int) $orden->etapa !== 1), 'nullable', 'date'],
            'hora_recepcion' => ['nullable', 'date_format:H:i'],
            'fecha_estimada_entrega' => ['nullable', 'date', Rule::when($request->filled('fecha_recepcion'), ['after_or_equal:fecha_recepcion'])],
            'hora_estimada_entrega' => ['nullable', 'date_format:H:i'],

            'cliente_nombre' => ['required', 'string', 'max:180'],
            'cliente_contacto' => ['nullable', 'string', 'max:180'],
            'cliente_empresa' => ['nullable', 'string', 'max:180'],
            'cliente_nit' => ['nullable', 'string', 'max:40'],
            'cliente_celular' => ['nullable', 'string', 'max:80'],
            'cliente_telefono' => ['nullable', 'string', 'max:80'],
            'cliente_direccion' => ['nullable', 'string', 'max:255'],
            'cliente_email' => ['nullable', 'email', 'max:180'],

            'vehiculo_marca_serie' => ['nullable', 'string', 'max:120'],
            'vehiculo_modelo' => ['nullable', 'string', 'max:120'],
            'vehiculo_anio' => ['nullable', 'integer', 'min:1900', "max:{$anioMaximo}"],
            'vehiculo_motor' => ['nullable', 'string', 'max:120'],
            'vehiculo_color' => ['nullable', 'string', 'max:80'],
            'vehiculo_chasis' => ['nullable', 'required_without:vehiculo_placa', 'string', 'max:80'],
            'vehiculo_placa' => ['nullable', 'required_without:vehiculo_chasis', 'string', 'max:30'],
            'vehiculo_kilometraje' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'vehiculo_horas' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'vehiculo_cilindrada_cc' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'vehiculo_numero_empresa' => ['nullable', 'string', 'max:80'],
            'vehiculo_procedencia' => ['nullable', 'string', 'max:120'],

            'implemento_descripcion' => ['nullable', 'string', 'max:180'],
            'implemento_marca' => ['nullable', 'string', 'max:120'],
            'implemento_modelo' => ['nullable', 'string', 'max:120'],
            'implemento_anio' => ['nullable', 'integer', 'min:1900', "max:{$anioMaximo}"],
            'implemento_color' => ['nullable', 'string', 'max:80'],
            'implemento_numero_empresa' => ['nullable', 'string', 'max:80'],
            'implemento_procedencia' => ['nullable', 'string', 'max:120'],
            'implemento_chasis' => ['nullable', 'string', 'max:80'],

            'numero_orden_cliente' => ['nullable', 'string', 'max:80'],
            'codigo_cliente' => ['nullable', 'string', 'max:80'],
            'cantidad_llaves' => ['required', 'integer', 'min:0', 'max:20'],
            'nivel_combustible' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'inventario_recepcion' => ['nullable', 'array'],
            'inventario_recepcion.*' => ['nullable', 'boolean'],
            'observaciones_recepcion' => ['nullable', 'string', 'max:5000'],
            'diagnostico_actual' => ['nullable', 'string', 'max:10000'],
            'antecedentes_servicio' => ['nullable', 'string', 'max:10000'],
            'acciones_realizadas' => ['nullable', 'string', 'max:10000'],
            'conclusiones_servicio' => ['nullable', 'string', 'max:10000'],
            'repuestos_utilizados' => ['nullable', 'string', 'max:10000'],
            'recomendaciones' => ['nullable', 'string', 'max:10000'],
            'costo_total_interno' => ['nullable', 'numeric', 'gt:0', 'max:99999999999999'],

            'fecha_entrega_real' => ['nullable', 'date', Rule::when($request->filled('fecha_recepcion'), ['after_or_equal:fecha_recepcion'])],
            'hora_entrega_real' => ['nullable', 'date_format:H:i'],
            'vehiculo_kilometraje_salida' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'vehiculo_horas_salida' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'jefe_taller_responsable' => ['nullable', 'string', 'max:180'],
            'tecnico_asignado' => ['nullable', 'string', 'max:180'],
            'conformidad_cliente' => ['nullable', 'boolean'],

            // Bloques del formulario impreso. Las claves y los valores se
            // validan contra el catálogo, no contra lo que mande el navegador.
            'checklist' => ['nullable', 'array'],
            'checklist.*' => ['nullable', 'array'],
            'checklist.*.*' => ['nullable', 'string', 'max:20'],
            'trabajos_correctivos' => [
                'nullable', 'array',
                'max:'.(int) config('orden_servicio.max_trabajos_correctivos', 10),
            ],
            'trabajos_correctivos.*' => ['nullable', 'string', 'max:500'],
            'servicios_recomendados' => [
                'nullable', 'array',
                'max:'.(int) config('orden_servicio.max_servicios_recomendados', 3),
            ],
            'servicios_recomendados.*.descripcion' => ['nullable', 'string', 'max:500'],
            'servicios_recomendados.*.kilometraje' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'servicios_recomendados.*.horas' => ['nullable', 'numeric', 'min:0', 'max:999999999'],

            // Estado físico. La vista NO se acepta del navegador: se deduce en
            // el servidor a partir de la posición marcada.
            'marcas_dano' => ['nullable', 'array', 'max:'.(int) config('orden_servicio.max_marcas_dano', 30)],
            'marcas_dano.*.x' => ['required_with:marcas_dano.*.y', 'numeric', 'min:0', 'max:100'],
            'marcas_dano.*.y' => ['required_with:marcas_dano.*.x', 'numeric', 'min:0', 'max:100'],
            'marcas_dano.*.tipo' => [
                'nullable', 'string',
                Rule::in(array_keys((array) config('orden_servicio.tipos_dano', []))),
            ],
            'marcas_dano.*.observacion' => ['nullable', 'string', 'max:200'],

            'evidencias' => ['nullable', 'array', 'max:'.(int) config('orden_servicio.evidencias.max_por_orden', 12)],
            'evidencias.*' => [
                'file', 'image',
                'mimes:'.implode(',', (array) config('orden_servicio.evidencias.mimes', ['jpg', 'jpeg', 'png', 'webp'])),
                'max:'.(int) config('orden_servicio.evidencias.max_kb', 5120),
            ],
            'evidencias_existentes' => ['nullable', 'array'],
            'evidencias_existentes.*.descripcion' => ['nullable', 'string', 'max:200'],
            'evidencias_existentes.*.eliminar' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * Guarda los bloques del formulario impreso dentro de la misma transacción
     * que el resto de la OS.
     *
     * Se reescriben por completo en cada guardado: es un formulario, no un
     * historial. Lo que queda inalterable es la copia del cierre.
     */
    protected function guardarBloquesOperativos(OrdenServicio $orden, array $datos): void
    {
        $version = (int) config('orden_servicio.catalogo_version', 1);
        $categorias = (array) config('orden_servicio.checklist_categorias', []);
        $entrada = (array) ($datos['checklist'] ?? []);

        $orden->checklist()->delete();
        $filas = [];
        foreach ($categorias as $categoria => [$etiquetaCategoria, $claveCatalogo, $tipo]) {
            $catalogo = (array) config("orden_servicio.{$claveCatalogo}", []);
            $admitidos = OsChecklistRespuesta::valoresDe($categoria);
            $posicion = 0;

            foreach ($catalogo as $clave => $etiqueta) {
                $posicion++;
                $valor = (string) data_get($entrada, "{$categoria}.{$clave}", '');
                // Solo se guarda lo marcado, y solo si el valor es de los que
                // admite esa categoría. Nada llega directo desde el navegador.
                if ($valor === '' || ! in_array($valor, $admitidos, true)) {
                    continue;
                }

                $filas[] = [
                    'orden_servicio_id' => $orden->id,
                    'categoria' => $categoria,
                    'item_clave' => $clave,
                    'item_etiqueta' => $etiqueta,
                    'valor' => $valor,
                    'orden' => $posicion,
                    'catalogo_version' => $version,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }
        if ($filas !== []) {
            OsChecklistRespuesta::insert($filas);
        }

        $orden->trabajosCorrectivos()->delete();
        $posicion = 0;
        foreach ((array) ($datos['trabajos_correctivos'] ?? []) as $descripcion) {
            $descripcion = trim((string) $descripcion);
            if ($descripcion === '') {
                continue;
            }
            $orden->trabajosCorrectivos()->create([
                'orden' => ++$posicion,
                'descripcion' => $descripcion,
            ]);
        }

        $orden->serviciosRecomendados()->delete();
        $posicion = 0;
        foreach ((array) ($datos['servicios_recomendados'] ?? []) as $fila) {
            $descripcion = trim((string) data_get($fila, 'descripcion', ''));
            if ($descripcion === '') {
                continue;
            }
            $orden->serviciosRecomendados()->create([
                'orden' => ++$posicion,
                'descripcion' => $descripcion,
                'kilometraje' => data_get($fila, 'kilometraje') !== null && data_get($fila, 'kilometraje') !== ''
                    ? (int) data_get($fila, 'kilometraje')
                    : null,
                'horas' => data_get($fila, 'horas') !== null && data_get($fila, 'horas') !== ''
                    ? (float) data_get($fila, 'horas')
                    : null,
            ]);
        }
    }

    /**
     * Marcas sobre el diagrama y fotografías del estado del vehículo.
     *
     * Las marcas se reescriben enteras en cada guardado, igual que el resto de
     * los bloques del formulario. Las fotografías no: se conservan y solo se
     * quitan las que se marcaron para quitar, porque son archivos y borrarlos
     * y volver a subirlos no tendría sentido.
     *
     * @param  array<int, array{0: string, 1: string}>  $rutasEscritas
     * @param  array<int, array{0: string, 1: string}>  $archivosADescartar
     */
    protected function guardarEstadoFisico(
        OrdenServicio $orden,
        array $datos,
        Request $request,
        array &$rutasEscritas,
        array &$archivosADescartar,
    ): void {
        $version = (int) config('orden_servicio.catalogo_version', 1);
        $tipos = (array) config('orden_servicio.tipos_dano', []);
        $tipoPorDefecto = (string) array_key_first($tipos);

        $orden->marcasDano()->delete();
        $posicion = 0;
        foreach ((array) ($datos['marcas_dano'] ?? []) as $marca) {
            $x = data_get($marca, 'x');
            $y = data_get($marca, 'y');
            if ($x === null || $x === '' || $y === null || $y === '') {
                continue;
            }
            $x = min(100, max(0, (float) $x));
            $y = min(100, max(0, (float) $y));
            $tipo = (string) data_get($marca, 'tipo', $tipoPorDefecto);
            if (! array_key_exists($tipo, $tipos)) {
                $tipo = $tipoPorDefecto;
            }

            $orden->marcasDano()->create([
                // La vista se calcula aquí: el navegador solo manda la posición.
                'vista' => OsMarcaDano::vistaDe($x, $y),
                'pos_x' => round($x, 2),
                'pos_y' => round($y, 2),
                'tipo' => $tipo,
                'tipo_etiqueta' => (string) ($tipos[$tipo] ?? $tipo),
                'observacion' => trim((string) data_get($marca, 'observacion', '')) ?: null,
                'orden' => ++$posicion,
                'catalogo_version' => $version,
            ]);
        }

        $existentes = $orden->evidencias()->get()->keyBy('id');
        foreach ((array) ($datos['evidencias_existentes'] ?? []) as $id => $cambio) {
            $evidencia = $existentes->get((int) $id);
            if (! $evidencia) {
                continue;
            }
            if (filter_var(data_get($cambio, 'eliminar'), FILTER_VALIDATE_BOOLEAN)) {
                $archivosADescartar[] = [$evidencia->disco, $evidencia->ruta];
                if ($evidencia->ruta_miniatura) {
                    $archivosADescartar[] = [$evidencia->disco, $evidencia->ruta_miniatura];
                }
                $evidencia->delete();
                $existentes->forget((int) $id);

                continue;
            }
            $evidencia->update([
                'descripcion' => trim((string) data_get($cambio, 'descripcion', '')) ?: null,
            ]);
        }

        $subidas = $request->file('evidencias', []);
        if ($subidas !== [] && $subidas !== null) {
            $disco = (string) config('orden_servicio.evidencias.disco', 'evidencias');
            $tope = (int) config('orden_servicio.evidencias.max_por_orden', 12);
            $cabe = max(0, $tope - $existentes->count());
            if (count($subidas) > $cabe) {
                throw ValidationException::withMessages([
                    'evidencias' => "La OS admite hasta {$tope} fotografías.",
                ]);
            }

            $posicion = (int) $orden->evidencias()->max('orden');
            foreach ($subidas as $archivo) {
                $ruta = $archivo->store((string) $orden->id, $disco);
                if ($ruta === false) {
                    throw ValidationException::withMessages([
                        'evidencias' => 'No se pudo guardar una de las fotografías.',
                    ]);
                }
                $rutasEscritas[] = [$disco, $ruta];

                // getimagesize falla con archivos raros; la foto se guarda igual
                // y las dimensiones quedan vacías.
                $medidas = rescue(fn () => getimagesize($archivo->getRealPath()), null, report: false);

                // La miniatura es una comodidad, no un requisito: si GD no está
                // o la reducción falla, queda en null y la hoja enseña la
                // original. Nunca debe impedir que se guarde la fotografía.
                $rutaMiniatura = rescue(
                    fn () => $this->generarMiniatura($archivo->getRealPath(), $ruta, $disco),
                    null,
                    report: false
                );
                if ($rutaMiniatura !== null) {
                    $rutasEscritas[] = [$disco, $rutaMiniatura];
                }

                $orden->evidencias()->create([
                    'disco' => $disco,
                    'ruta' => $ruta,
                    'ruta_miniatura' => $rutaMiniatura,
                    'nombre_original' => mb_substr((string) $archivo->getClientOriginalName(), 0, 255),
                    'mime' => (string) ($archivo->getMimeType() ?: 'application/octet-stream'),
                    'tamano_bytes' => (int) $archivo->getSize(),
                    'ancho' => is_array($medidas) ? (int) $medidas[0] : null,
                    'alto' => is_array($medidas) ? (int) $medidas[1] : null,
                    'orden' => ++$posicion,
                    'subido_por' => $request->user()?->id,
                ]);
            }
        }
    }

    /**
     * Guarda la miniatura junto a la original y devuelve su ruta, o null si no
     * se pudo o no hacía falta.
     */
    protected function generarMiniatura(string $rutaFisica, string $rutaOriginal, string $disco): ?string
    {
        $miniatura = MiniaturaImagen::desdeConfiguracion()->generar($rutaFisica);
        if ($miniatura === null) {
            return null;
        }

        // Misma carpeta y mismo nombre base que la original, con sufijo: así se
        // ve de un vistazo a qué foto pertenece cada archivo del disco.
        $carpeta = trim(dirname($rutaOriginal), '.'.DIRECTORY_SEPARATOR);
        $base = pathinfo($rutaOriginal, PATHINFO_FILENAME);
        $destino = ($carpeta !== '' ? $carpeta.'/' : '').$base.'_mini.'.$miniatura['extension'];

        if (! Storage::disk($disco)->put($destino, $miniatura['contenido'])) {
            return null;
        }

        return $destino;
    }

    protected function camposEditables(): array
    {
        return [
            'nombre', 'forma_contacto_cliente', 'fecha_ingreso_coordinada',
            'hora_ingreso_coordinada', 'fecha_recepcion', 'hora_recepcion',
            'fecha_estimada_entrega', 'hora_estimada_entrega',
            'cliente_contacto', 'cliente_celular', 'cliente_telefono',
            'cliente_direccion', 'cliente_email',
            'vehiculo_kilometraje', 'vehiculo_horas', 'vehiculo_cilindrada_cc',
            'vehiculo_numero_empresa', 'vehiculo_procedencia',
            'implemento_color', 'implemento_numero_empresa',
            'implemento_procedencia', 'implemento_chasis',
            'numero_orden_cliente', 'codigo_cliente', 'cantidad_llaves',
            'nivel_combustible', 'inventario_recepcion', 'observaciones_recepcion',
            'diagnostico_actual', 'recomendaciones', 'costo_total_interno',
            'antecedentes_servicio', 'acciones_realizadas', 'conclusiones_servicio', 'repuestos_utilizados',
            'fecha_entrega_real', 'hora_entrega_real',
            'vehiculo_kilometraje_salida', 'vehiculo_horas_salida',
            'jefe_taller_responsable', 'tecnico_asignado', 'conformidad_cliente',
        ];
    }
}
