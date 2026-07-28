<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Sucursal extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'sucursales';

    protected $fillable = [
        'codigo', 'nombre', 'ciudad', 'direccion', 'telefono', 'activo',
    ];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function usuarios()
    {
        return $this->hasMany(User::class, 'sucursal_id');
    }

    public function clientes()
    {
        return $this->hasMany(Cliente::class);
    }

    public function vehiculos()
    {
        return $this->hasMany(Vehiculo::class);
    }

    public function proformas()
    {
        return $this->hasMany(Proforma::class);
    }

    public function ordenesServicio()
    {
        return $this->hasMany(OrdenServicio::class);
    }

    public function scopeActivas($query)
    {
        return $query->where('activo', true);
    }

    /** Integridad: una sucursal con usuarios activos no puede eliminarse. */
    public function tieneUsuariosActivos(): bool
    {
        return $this->usuarios()->where('activo', true)->exists();
    }
}
