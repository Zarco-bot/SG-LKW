<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name', 'email', 'password',
        'rol_id', 'sucursal_id', 'alcance',
        'activo', 'must_change_password', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'activo' => 'boolean',
            'must_change_password' => 'boolean',
        ];
    }

    /** Cache por peticion de los slugs de permisos del usuario. */
    protected ?array $permisosCache = null;

    // ==================== RELACIONES ====================

    public function rol()
    {
        return $this->belongsTo(Rol::class, 'rol_id')->withTrashed();
    }

    public function sucursal()
    {
        return $this->belongsTo(Sucursal::class, 'sucursal_id')->withTrashed();
    }

    public function proformasCreadas()
    {
        return $this->hasMany(Proforma::class, 'creado_por');
    }

    public function ordenesServicioCreadas()
    {
        return $this->hasMany(OrdenServicio::class, 'creado_por');
    }

    /** Sucursales adicionales autorizadas (ademas de la principal). */
    public function sucursalesAdicionales()
    {
        return $this->belongsToMany(Sucursal::class, 'user_sucursal', 'user_id', 'sucursal_id')
            ->withTimestamps();
    }

    /** Permisos concedidos directamente a esta cuenta por una autoridad. */
    public function permisosDirectos()
    {
        return $this->belongsToMany(Permiso::class, 'permisos_usuario', 'user_id', 'permiso_id')
            ->withPivot(['concedido_por', 'concedido_en'])
            ->withTimestamps();
    }

    // ==================== ROL / PERMISOS ====================

    public function rolSlug(): ?string
    {
        return $this->rol?->slug;
    }

    public function esSuperadmin(): bool
    {
        return $this->activo && $this->rol?->activo && $this->rol?->slug === 'superadmin';
    }

    /**
     * Autorizacion granular "modulo.accion". El superadmin tiene todo. Una
     * cuenta desactivada no tiene ningun permiso.
     */
    public function tienePermiso(string $slug): bool
    {
        if (! $this->activo) {
            return false;
        }
        if ($this->enVistaNacional() && ! str_ends_with($slug, '.ver')) {
            return false;
        }
        if ($this->esSuperadmin()) {
            return true;
        }
        if ($this->permisosCache === null) {
            $rol = ($this->rol && $this->rol->activo)
                ? $this->rol->permisos()->pluck('slug')->all()
                : [];
            $directos = $this->permisosDirectos()->pluck('slug')->all();
            $this->permisosCache = array_values(array_unique(array_merge($rol, $directos)));
        }

        return in_array($slug, $this->permisosCache, true);
    }

    // ==================== ALCANCE / SUCURSAL ====================

    public function alcanceEfectivo(): string
    {
        return $this->alcance ?? $this->rol?->alcance ?? 'sucursal';
    }

    public function esNacional(): bool
    {
        return $this->activo && $this->rol?->activo
            && ($this->esSuperadmin() || $this->alcanceEfectivo() === 'nacional');
    }

    /** Contexto elegido expresamente: consolidado nacional de solo consulta. */
    public function enVistaNacional(): bool
    {
        return session('vista_nacional', false) === true && $this->esNacional();
    }

    /**
     * Sucursales activas que el usuario PUEDE elegir al iniciar sesion.
     * - Nacional / superadmin: las tres sucursales activas.
     * - Local: su sucursal principal + las adicionales asignadas (activas).
     */
    public function sucursalesAutorizadas(): Collection
    {
        if ($this->esNacional()) {
            return Sucursal::activas()->orderBy('nombre')->get();
        }

        $ids = collect([$this->sucursal_id])
            ->merge($this->sucursalesAdicionales()->pluck('sucursales.id'))
            ->filter()
            ->unique();

        return Sucursal::activas()->whereIn('id', $ids)->orderBy('nombre')->get();
    }

    /** ¿Puede el usuario trabajar en la sucursal indicada? (validado en servidor) */
    public function puedeUsarSucursal(?int $sucursalId): bool
    {
        if ($sucursalId === null) {
            return false;
        }

        return $this->sucursalesAutorizadas()->contains('id', $sucursalId);
    }

    /**
     * Sucursales que filtran las consultas segun la sucursal ACTIVA de la
     * sesion: una sucursal de trabajo o las autorizadas de la vista nacional.
     * Devuelve [] si aun no se eligio (el middleware obliga a elegir antes).
     */
    public function sucursalesFiltro(): array
    {
        if ($this->enVistaNacional()) {
            return $this->sucursalesAutorizadas()->modelKeys();
        }
        $activa = (int) session('sucursal_activa_id', 0);

        return $activa > 0 ? [$activa] : [];
    }

    public function puedeConsultarSucursal(int $sucursalId): bool
    {
        return in_array($sucursalId, array_map('intval', $this->sucursalesFiltro()), true);
    }

    /** Un administrador nunca puede controlar cuentas superiores a la suya. */
    public function puedeAdministrarUsuario(User $destino): bool
    {
        if (! $this->activo || ! $this->rol?->activo) {
            return false;
        }
        if ($this->esSuperadmin()) {
            return true;
        }
        if ($destino->rol?->slug === 'superadmin') {
            return false;
        }
        if ($destino->alcanceEfectivo() === 'nacional' && ! $this->esNacional()) {
            return false;
        }

        $permisosDestino = $destino->rol?->permisos()->pluck('slug')->all() ?? [];

        return empty(array_diff($permisosDestino, $this->permisosEfectivos()));
    }

    public function scopeActivos($query)
    {
        return $query->where('activo', true);
    }

    // ==================== AUTORIDAD PARA ASIGNAR ROLES/ALCANCE ====================
    // Reglas server-side que impiden la escalada de privilegios: un administrador
    // de usuarios NUNCA puede otorgar mas de lo que el mismo tiene.

    /** Slugs de permisos efectivos del actor (todos, si es superadmin). */
    public function permisosEfectivos(): array
    {
        if ($this->esSuperadmin()) {
            return Permiso::pluck('slug')->all();
        }

        $rol = ($this->rol && $this->rol->activo)
            ? $this->rol->permisos()->pluck('slug')->all()
            : [];
        $directos = $this->permisosDirectos()->pluck('slug')->all();

        return array_values(array_unique(array_merge($rol, $directos)));
    }

    /** Solo una autoridad expresamente autorizada puede otorgar alcance nacional. */
    public function puedeOtorgarAlcanceNacional(): bool
    {
        return $this->esSuperadmin() || $this->tienePermiso('privilegios.otorgar_nacional');
    }

    /**
     * ¿Puede este actor ASIGNAR el rol dado a un usuario?
     * - Nunca un rol inactivo.
     * - El rol "superadmin" solo lo asigna un superadmin.
     * - Ningun rol con permisos que el actor no posea (no asignar un rol
     *   con mas privilegios que los propios).
     */
    public function puedeAsignarRol(Rol $rol): bool
    {
        if (! $rol->activo) {
            return false;
        }
        if ($rol->slug === 'superadmin') {
            return $this->esSuperadmin();
        }
        if ($this->esSuperadmin()) {
            return true;
        }
        $delRol = $rol->permisos()->pluck('slug')->all();

        // El rol no debe tener ningun permiso que el actor no tenga.
        return empty(array_diff($delRol, $this->permisosEfectivos()));
    }

    /**
     * ¿Puede el actor asignar el ALCANCE efectivo que resulta de combinar el
     * alcance explicito con el del rol? Otorgar nacional (directo o via un rol
     * nacional) exige autoridad expresa.
     */
    public function puedeAsignarAlcance(?string $alcanceExplicito, Rol $rol): bool
    {
        $resultante = $alcanceExplicito ?: $rol->alcance;
        if ($resultante === 'nacional') {
            return $this->puedeOtorgarAlcanceNacional();
        }

        return true;
    }

    // ==================== PRESENTACION ====================

    public function getRolLabelAttribute(): string
    {
        return $this->rol?->nombre ?? 'Sin rol';
    }
}
