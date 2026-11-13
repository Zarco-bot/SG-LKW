<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Proforma extends Model
{
    public const BORRADOR = 'borrador';

    public const EN_REVISION = 'en_revision';

    public const ACEPTADA = 'aceptada';

    public const ANULADA = 'anulada';

    public const RECHAZADA = 'rechazada';

    protected $fillable = [
        'sucursal_id', 'cliente_id', 'vehiculo_id', 'creado_por', 'actualizado_por',
        'gestion', 'correlativo', 'numero', 'estado', 'fecha', 'validez_dias',
        'referencia_os', 'orden_servicio_id', 'proforma_anterior_id',
        'etapa_servicio', 'revision', 'es_prueba',
        'cliente_nombre', 'cliente_empresa', 'cliente_contacto', 'cliente_nit',
        'cliente_celular', 'cliente_telefono', 'cliente_direccion', 'cliente_email',
        'vehiculo_marca_serie', 'vehiculo_modelo', 'vehiculo_anio', 'vehiculo_motor',
        'vehiculo_color', 'vehiculo_chasis', 'vehiculo_placa', 'vehiculo_kilometraje',
        'implemento_descripcion', 'implemento_marca', 'implemento_modelo', 'implemento_anio',
        'costo_por_ut_snapshot', 'umbral_beneficio_snapshot', 'subtotal', 'descuento',
        'parametros_economicos_snapshot',
        'total', 'costo_interno_repuestos', 'indicador_beneficio', 'forma_pago',
        'nota_cliente', 'observaciones_internas', 'enviada_at', 'aceptada_at',
        'anulada_at', 'anulada_por', 'motivo_anulacion',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'revision' => 'integer',
            'es_prueba' => 'boolean',
            'vehiculo_anio' => 'integer',
            'vehiculo_kilometraje' => 'integer',
            'implemento_anio' => 'integer',
            'costo_por_ut_snapshot' => 'decimal:2',
            'umbral_beneficio_snapshot' => 'decimal:4',
            'parametros_economicos_snapshot' => 'array',
            'subtotal' => 'decimal:2',
            'descuento' => 'decimal:2',
            'total' => 'decimal:2',
            'costo_interno_repuestos' => 'decimal:2',
            'indicador_beneficio' => 'decimal:4',
            'enviada_at' => 'datetime',
            'aceptada_at' => 'datetime',
            'anulada_at' => 'datetime',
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

    public function creador()
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    public function actualizador()
    {
        return $this->belongsTo(User::class, 'actualizado_por');
    }

    public function items()
    {
        return $this->hasMany(ProformaItem::class)->orderBy('tipo')->orderBy('posicion');
    }

    public function aceptacion()
    {
        return $this->hasOne(ProformaAceptacion::class);
    }

    public function ordenServicio()
    {
        return $this->belongsTo(OrdenServicio::class);
    }

    public function proformaAnterior()
    {
        return $this->belongsTo(self::class, 'proforma_anterior_id');
    }

    public function revisionesSiguientes()
    {
        return $this->hasMany(self::class, 'proforma_anterior_id');
    }

    public function esEditable(): bool
    {
        return in_array($this->estado, [self::BORRADOR, self::EN_REVISION], true);
    }

    public function esParteDos(): bool
    {
        return $this->etapa_servicio === 'parte_2';
    }

    public function getEstadoLabelAttribute(): string
    {
        return match ($this->estado) {
            self::BORRADOR => 'Borrador',
            self::EN_REVISION => 'En revisión con el cliente',
            self::ACEPTADA => 'Aceptada',
            self::ANULADA => 'Anulada',
            self::RECHAZADA => 'Rechazada por el cliente',
            default => ucfirst($this->estado),
        };
    }

    public function scopeDeSucursal($query, int $sucursalId)
    {
        return $query->where('sucursal_id', $sucursalId);
    }
}
