<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Cliente extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'sucursal_id', 'nombre', 'empresa', 'persona_contacto', 'nit',
        'celular', 'telefono', 'direccion', 'email',
    ];

    public function sucursal()
    {
        return $this->belongsTo(Sucursal::class);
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
}
