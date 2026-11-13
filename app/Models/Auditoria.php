<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Bitacora de auditoria. Solo se inserta y se consulta: la aplicacion nunca
 * la actualiza ni la borra (solo lectura desde la UI).
 */
class Auditoria extends Model
{
    protected $table = 'auditoria';

    public $timestamps = false;   // solo created_at, escrito manualmente

    protected $fillable = [
        'user_id', 'email', 'accion', 'modulo', 'descripcion', 'resultado',
        'ip', 'user_agent', 'sucursal_id', 'datos_antes', 'datos_despues', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'datos_antes' => 'array',
            'datos_despues' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function sucursal()
    {
        return $this->belongsTo(Sucursal::class, 'sucursal_id');
    }

    // Acciones registradas (referencia central para codigo y pruebas)
    public const LOGIN = 'login';

    public const LOGIN_FALLIDO = 'login_fallido';

    public const BLOQUEO_TEMPORAL = 'bloqueo_temporal';

    public const LOGOUT = 'logout';

    public const ACCESO_DENEGADO = 'acceso_denegado';

    public const SUCURSAL_SELECCIONADA = 'sucursal_seleccionada';

    public const USUARIO_CREADO = 'usuario_creado';

    public const USUARIO_EDITADO = 'usuario_editado';

    public const USUARIO_ACTIVADO = 'usuario_activado';

    public const USUARIO_DESACTIVADO = 'usuario_desactivado';

    public const CAMBIO_ROL = 'cambio_rol';

    public const CAMBIO_SUCURSAL = 'cambio_sucursal';

    public const PASSWORD_RESET = 'password_reset';

    public const ROL_CREADO = 'rol_creado';

    public const ROL_EDITADO = 'rol_editado';

    public const SUCURSAL_EDITADA = 'sucursal_editada';

    public const PROFORMA_CREADA = 'proforma_creada';

    public const PROFORMA_EDITADA = 'proforma_editada';

    public const PROFORMA_ENVIADA = 'proforma_enviada';

    public const PROFORMA_ACEPTADA = 'proforma_aceptada';

    public const PROFORMA_ANULADA = 'proforma_anulada';

    public const PROFORMA_ELIMINADA = 'proforma_eliminada';

    public const PARAMETRO_PROFORMA_MODIFICADO = 'parametro_proforma_modificado';

    public const ORDEN_SERVICIO_CREADA = 'orden_servicio_creada';

    public const ORDEN_SERVICIO_EDITADA = 'orden_servicio_editada';

    public const ORDEN_SERVICIO_MANTENIMIENTO = 'orden_servicio_mantenimiento';

    public const ORDEN_SERVICIO_LISTA_CIERRE = 'orden_servicio_lista_cierre';

    public const ORDEN_SERVICIO_EXCEPCION_SOLICITADA = 'orden_servicio_excepcion_solicitada';

    public const ORDEN_SERVICIO_EXCEPCION_RESUELTA = 'orden_servicio_excepcion_resuelta';

    public const ORDEN_SERVICIO_CERRADA = 'orden_servicio_cerrada';

    public const ORDEN_SERVICIO_REABIERTA = 'orden_servicio_reabierta';

    public const ORDEN_SERVICIO_ANULADA = 'orden_servicio_anulada';

    public const PROFORMA_AMPLIACION_CREADA = 'proforma_ampliacion_creada';

    public const PROFORMA_DESBLOQUEO_SOLICITADO = 'proforma_desbloqueo_solicitado';

    public const PROFORMA_DESBLOQUEO_RESUELTO = 'proforma_desbloqueo_resuelto';
}
