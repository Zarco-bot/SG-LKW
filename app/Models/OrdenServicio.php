<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class OrdenServicio extends Model
{
    public const ABIERTA = 'abierta';

    public const EN_MANTENIMIENTO = 'en_mantenimiento';

    public const LISTA_CIERRE = 'lista_cierre';

    public const CERRADA = 'cerrada';

    public const ANULADA = 'anulada';

    protected $table = 'ordenes_servicio';

    protected $fillable = [
        'sucursal_id', 'cliente_id', 'vehiculo_id', 'proforma_inicial_id',
        'proforma_final_id',
        'creado_por', 'actualizado_por', 'gestion', 'correlativo', 'numero',
        'nombre', 'es_prueba', 'estado', 'etapa', 'fecha_recepcion',
        'forma_contacto_cliente', 'fecha_ingreso_coordinada',
        'hora_ingreso_coordinada',
        'hora_recepcion', 'fecha_estimada_entrega', 'hora_estimada_entrega',
        'cliente_nombre', 'cliente_contacto', 'cliente_empresa', 'cliente_nit', 'cliente_celular',
        'cliente_telefono', 'cliente_direccion', 'cliente_email',
        'vehiculo_marca_serie', 'vehiculo_modelo', 'vehiculo_anio',
        'vehiculo_motor', 'vehiculo_color', 'vehiculo_chasis', 'vehiculo_placa',
        'vehiculo_kilometraje', 'vehiculo_horas', 'implemento_descripcion',
        'vehiculo_cilindrada_cc', 'vehiculo_numero_empresa',
        'vehiculo_procedencia', 'implemento_marca', 'implemento_modelo',
        'implemento_anio', 'implemento_color', 'implemento_numero_empresa',
        'implemento_procedencia', 'implemento_chasis',
        'numero_orden_cliente', 'codigo_cliente', 'numero_factura',
        'cantidad_llaves', 'nivel_combustible', 'inventario_recepcion',
        'observaciones_recepcion', 'diagnostico_actual', 'recomendaciones',
        'datos_adicionales', 'costo_total_interno', 'total_final',
        'indicador_beneficio', 'umbral_beneficio_cierre', 'lock_version',
        'lista_cierre_at', 'lista_cierre_por', 'cerrada_at', 'cerrada_por',
        'anulada_at', 'anulada_por', 'motivo_anulacion',
        'fecha_entrega_real', 'hora_entrega_real',
        'vehiculo_kilometraje_salida', 'vehiculo_horas_salida',
        'jefe_taller_responsable', 'tecnico_asignado',
        'conformidad_cliente', 'conformidad_cliente_at',
        'antecedentes_servicio', 'acciones_realizadas', 'conclusiones_servicio', 'repuestos_utilizados',
    ];

    protected function casts(): array
    {
        return [
            'es_prueba' => 'boolean',
            'etapa' => 'integer',
            'fecha_ingreso_coordinada' => 'date',
            'fecha_recepcion' => 'date',
            'fecha_estimada_entrega' => 'date',
            'vehiculo_anio' => 'integer',
            'vehiculo_kilometraje' => 'integer',
            'vehiculo_horas' => 'decimal:2',
            'vehiculo_cilindrada_cc' => 'integer',
            'implemento_anio' => 'integer',
            'nivel_combustible' => 'decimal:2',
            'inventario_recepcion' => 'array',
            'datos_adicionales' => 'array',
            'costo_total_interno' => 'decimal:2',
            'total_final' => 'decimal:2',
            'indicador_beneficio' => 'decimal:4',
            'umbral_beneficio_cierre' => 'decimal:4',
            'lock_version' => 'integer',
            'lista_cierre_at' => 'datetime',
            'cerrada_at' => 'datetime',
            'anulada_at' => 'datetime',
            'fecha_entrega_real' => 'date',
            'vehiculo_kilometraje_salida' => 'integer',
            'vehiculo_horas_salida' => 'decimal:2',
            'conformidad_cliente' => 'boolean',
            'conformidad_cliente_at' => 'datetime',
        ];
    }

    public function sucursal()
    {
        return $this->belongsTo(Sucursal::class);
    }

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    public function vehiculo()
    {
        return $this->belongsTo(Vehiculo::class);
    }

    public function proformaInicial()
    {
        return $this->belongsTo(Proforma::class, 'proforma_inicial_id');
    }

    public function proformaFinal()
    {
        return $this->belongsTo(Proforma::class, 'proforma_final_id');
    }

    public function proformas()
    {
        return $this->hasMany(Proforma::class)->orderBy('revision')->orderBy('id');
    }

    public function creador()
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    public function actualizador()
    {
        return $this->belongsTo(User::class, 'actualizado_por');
    }

    public function aprobacionesRatio()
    {
        return $this->hasMany(OrdenServicioAprobacionRatio::class)
            ->latest('id');
    }

    public function cierres()
    {
        return $this->hasMany(OrdenServicioCierre::class)
            ->orderByDesc('version');
    }

    // ==================== bloques operativos del formulario ====================

    public function checklist()
    {
        return $this->hasMany(OsChecklistRespuesta::class, 'orden_servicio_id')
            ->orderBy('categoria')
            ->orderBy('orden');
    }

    public function trabajosCorrectivos()
    {
        return $this->hasMany(OsTrabajoCorrectivo::class, 'orden_servicio_id')
            ->orderBy('orden');
    }

    public function serviciosRecomendados()
    {
        return $this->hasMany(OsServicioRecomendado::class, 'orden_servicio_id')
            ->orderBy('orden');
    }

    /** Marcas del jefe de taller sobre el diagrama del vehículo. */
    public function marcasDano()
    {
        return $this->hasMany(OsMarcaDano::class, 'orden_servicio_id')
            ->orderBy('orden');
    }

    /** Fotografías del estado del vehículo. */
    public function evidencias()
    {
        return $this->hasMany(OsEvidencia::class, 'orden_servicio_id')
            ->orderBy('orden');
    }

    public function registrosUtDiarios()
    {
        return $this->hasMany(RegistroUtDiario::class, 'orden_servicio_id');
    }

    /**
     * Respuestas de una categoría, indexadas por clave de ítem.
     */
    public function respuestasDe(string $categoria): Collection
    {
        return $this->checklist
            ->where('categoria', $categoria)
            ->keyBy('item_clave');
    }

    /**
     * Inventario de la OS, compatible con las órdenes anteriores.
     *
     * Las OS nuevas guardan cada respuesta en os_checklist_respuestas. Las
     * anteriores solo tienen el JSON inventario_recepcion: para esas se lee de
     * ahí y se acompaña del catálogo con el que se registraron, incluidas las
     * claves generales que el formulario impreso luego desglosó.
     *
     * @return array<int, array{clave: string, etiqueta: string, presente: bool, heredado: bool}>
     */
    public function inventarioParaMostrar(): array
    {
        $catalogo = (array) config('orden_servicio.inventario_recepcion', []);
        $heredado = (array) config('orden_servicio.inventario_heredado', []);
        $relacional = $this->respuestasDe(OsChecklistRespuesta::INVENTARIO);

        if ($relacional->isNotEmpty()) {
            return $relacional->map(fn (OsChecklistRespuesta $r) => [
                'clave' => $r->item_clave,
                'etiqueta' => $r->item_etiqueta ?: ($catalogo[$r->item_clave] ?? $r->item_clave),
                'presente' => $r->marcado(),
                'heredado' => ! array_key_exists($r->item_clave, $catalogo),
            ])->values()->all();
        }

        // Orden anterior: el JSON manda, y se muestran también las claves
        // generales que ya no están en el catálogo vigente.
        $guardado = (array) ($this->inventario_recepcion ?? []);
        $claves = $catalogo;
        foreach ($guardado as $clave => $valor) {
            if (! array_key_exists($clave, $claves)) {
                $claves[$clave] = $heredado[$clave] ?? ucfirst(str_replace('_', ' ', $clave));
            }
        }

        $filas = [];
        foreach ($claves as $clave => $etiqueta) {
            $filas[] = [
                'clave' => $clave,
                'etiqueta' => $etiqueta,
                'presente' => (bool) ($guardado[$clave] ?? false),
                'heredado' => ! array_key_exists($clave, $catalogo),
            ];
        }

        return $filas;
    }

    public function ultimoCierre()
    {
        return $this->hasOne(OrdenServicioCierre::class)
            ->latestOfMany('version');
    }

    public function admiteEdicion(): bool
    {
        return in_array($this->estado, [self::ABIERTA, self::EN_MANTENIMIENTO], true);
    }

    public function scopeDeSucursal($query, int $sucursalId)
    {
        return $query->where('sucursal_id', $sucursalId);
    }

    public function getEstadoLabelAttribute(): string
    {
        return match ($this->estado) {
            self::ABIERTA => 'Abierta',
            self::EN_MANTENIMIENTO => 'En mantenimiento',
            self::LISTA_CIERRE => 'Lista para cierre',
            self::CERRADA => 'Cerrada',
            self::ANULADA => 'Anulada',
            default => ucfirst(str_replace('_', ' ', $this->estado)),
        };
    }
}
