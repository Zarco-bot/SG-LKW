<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProformaAceptacion extends Model
{
    protected $table = 'proforma_aceptaciones';

    protected $fillable = [
        'proforma_id', 'registrada_por', 'metodo', 'referencia', 'observacion', 'aceptada_at',
    ];

    protected function casts(): array
    {
        return ['aceptada_at' => 'datetime'];
    }

    public function proforma()
    {
        return $this->belongsTo(Proforma::class);
    }

    public function registradaPor()
    {
        return $this->belongsTo(User::class, 'registrada_por');
    }
}
