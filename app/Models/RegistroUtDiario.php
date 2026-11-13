<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RegistroUtDiario extends Model
{
    protected $table = 'registros_ut_diarios';

    protected $fillable = ['orden_servicio_id', 'fecha', 'tecnico_nombre', 'ut', 'observacion', 'creado_por', 'actualizado_por'];

    protected function casts(): array
    {
        return ['fecha' => 'date', 'ut' => 'decimal:2'];
    }

    public function ordenServicio()
    {
        return $this->belongsTo(OrdenServicio::class);
    }
}
