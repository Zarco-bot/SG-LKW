<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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
        'creado_por', 'actualizado_por', 'gestion', 'correlativo', 'numero',
        'nombre', 'es_prueba', 'estado', 'etapa', 'fecha_recepcion',
        'hora_recepcion', 'fecha_estimada_entrega', 'hora_estimada_entrega',
        'cliente_nombre', 'cliente_empresa', 'cliente_nit', 'cliente_celular',
        'cliente_telefono', 'cliente_direccion', 'cliente_email',
        'vehiculo_marca_serie', 'vehiculo_modelo', 'vehiculo_anio',
        'vehiculo_motor', 'vehiculo_color', 'vehiculo_chasis', 'vehiculo_placa',
        'vehiculo_kilometraje', 'vehiculo_horas', 'implemento_descripcion',
        'implemento_marca', 'implemento_modelo', 'implemento_anio',
        'numero_orden_cliente', 'codigo_cliente', 'numero_factura',
        'cantidad_llaves', 'nivel_combustible', 'inventario_recepcion',
        'observaciones_recepcion', 'diagnostico_actual', 'recomendaciones',
        'datos_adicionales', 'indicador_beneficio', 'lista_cierre_at', 'cerrada_at',
    ];

    protected function casts(): array
    {
        return [
            'es_prueba' => 'boolean',
            'etapa' => 'integer',
            'fecha_recepcion' => 'date',
            'fecha_estimada_entrega' => 'date',
            'vehiculo_anio' => 'integer',
            'vehiculo_kilometraje' => 'integer',
            'vehiculo_horas' => 'decimal:2',
            'implemento_anio' => 'integer',
            'nivel_combustible' => 'decimal:2',
            'inventario_recepcion' => 'array',
            'datos_adicionales' => 'array',
            'indicador_beneficio' => 'decimal:4',
            'lista_cierre_at' => 'datetime',
            'cerrada_at' => 'datetime',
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
