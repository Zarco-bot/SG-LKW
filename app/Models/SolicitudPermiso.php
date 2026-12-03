<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SolicitudPermiso extends Model
{
    protected $table = 'solicitudes_permisos';
    protected $fillable = ['user_id', 'permiso_id', 'proforma_id', 'motivo', 'estado', 'revisado_por', 'revisado_en', 'observacion', 'consumido_en'];
    protected function casts(): array
    {
        return ['revisado_en' => 'datetime', 'consumido_en' => 'datetime'];
    }
    public function usuario() { return $this->belongsTo(User::class, 'user_id'); }
    public function permiso() { return $this->belongsTo(Permiso::class, 'permiso_id'); }
    public function proforma() { return $this->belongsTo(Proforma::class); }
    public function revisor() { return $this->belongsTo(User::class, 'revisado_por'); }
    public function estaPendiente(): bool { return $this->estado === 'pendiente'; }
}
