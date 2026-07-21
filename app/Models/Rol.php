<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Rol extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'roles';

    protected $fillable = [
        'slug', 'nombre', 'descripcion', 'alcance', 'es_sistema', 'activo',
    ];

    protected function casts(): array
    {
        return [
            'es_sistema' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    public function permisos()
    {
        return $this->belongsToMany(Permiso::class, 'permiso_rol', 'rol_id', 'permiso_id')
            ->withTimestamps();
    }

    public function usuarios()
    {
        return $this->hasMany(User::class, 'rol_id');
    }

    public function scopeActivos($query)
    {
        return $query->where('activo', true);
    }

    public function esSuperadmin(): bool
    {
        return $this->slug === 'superadmin';
    }

    public function tienePermiso(string $slug): bool
    {
        return $this->permisos->contains('slug', $slug);
    }
}
