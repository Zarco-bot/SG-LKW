# Usuarios, roles y permisos

## Modelo

- **Permisos** con formato `modulo.accion` (p. ej. `usuarios.crear`). Se
  resuelven con `Gate::before`; el superadministrador pasa todas las
  verificaciones.
- **Roles** son colecciones configurables de permisos, con un **alcance**
  (`sucursal` o `nacional`). Editables desde Administración → Roles y permisos,
  y ampliables **sin reprogramar**.
- **Usuarios** tienen un rol y una sucursal principal; su alcance puede
  sobrescribir el del rol.
- Toda verificación ocurre **en el servidor** (middleware `permiso:` en las
  rutas). Ocultar botones o ítems de menú es solo cosmético.

## Catálogo de permisos

Además de la administración, el recorrido actual incorpora proformas, órdenes
de servicio y parámetros globales.

| Módulo | Acciones |
|---|---|
| `panel` | ver |
| `usuarios` | ver, crear, editar, desactivar, resetear_password |
| `roles` | ver, crear, editar |
| `sucursales` | ver, editar |
| `auditoria` | ver |
| `proformas` | ver, crear, editar, aceptar, anular, eliminar |
| `ordenes_servicio` | ver, crear, editar, cerrar, reabrir, anular, aprobar_excepcion_ratio |
| `parametros_proforma` | ver, editar |
| `privilegios` | otorgar_nacional (privilegio especial) |

`privilegios.otorgar_nacional` es especial: **no** se incluye en el comodín
`usuarios.*`; por defecto solo lo tiene el superadministrador. Sin él, ni
siquiera un administrador de usuarios puede conceder alcance nacional.

## Roles iniciales — PROVISIONALES

> Estos 13 roles son una **propuesta de la Fase 0**, claramente provisional.
> Reflejan las áreas de LKW y **deben ser revisados y aprobados** (ver
> `DECISIONES_PENDIENTES_LKW.md`). Se editan desde la administración sin tocar
> código. La mayoría de los roles operativos solo tienen `panel.ver` porque sus
> módulos aún no existen: ganarán permisos cuando se construyan.

| Rol (slug) | Nombre | Alcance | Permisos iniciales | Activo |
|---|---|---|---|---|
| superadmin | Superadministrador | nacional | TODOS | sí |
| gerente_general | Gerente General | nacional | administración de consulta + proformas.* + ordenes_servicio.* + parametros_proforma.* | sí |
| gerente_servicios | Gerente de Servicios | nacional | panel.ver, usuarios.ver | sí |
| jefe_administrativo | Jefe Administrativo Nacional | nacional | panel.ver, usuarios.*, sucursales.ver, auditoria.ver | sí |
| jefe_taller | Jefe de Taller | sucursal | proformas.* + ver/crear/editar/cerrar/reabrir/anular OS; **no** aprobar su propia excepción | sí |
| tecnico | Técnico | sucursal | panel.ver | sí |
| asistente_comercial | Asistente Administrativa Comercial | sucursal | panel.ver | sí |
| ventas_repuestos | Ejecutivo de Ventas de Repuestos | sucursal | panel.ver | sí |
| almacen | Personal de Almacén | sucursal | panel.ver | sí |
| rrhh | Recursos Humanos | nacional | panel.ver, usuarios.ver | sí |
| marketing | Marketing | nacional | panel.ver | sí |
| consulta | Usuario de consulta | sucursal | panel.ver | sí |
| cliente | Cliente (futuro) | sucursal | — | **no** |

## Prevención de escalada de privilegios (server-side)

Reglas comprobadas en el servidor al crear o editar usuarios:

- Solo un superadministrador puede crear o asignar el rol superadministrador.
- Nadie puede asignar un rol con **más** permisos que los propios.
- El alcance **nacional** exige el privilegio `privilegios.otorgar_nacional`.
- No se pueden asignar roles **inactivos**.
- Se protege al **último** superadministrador activo (no puede degradarse).
- La edición no permite escalar de forma indirecta.
- Cada intento indebido queda **auditado** (`acceso_denegado`).
- Resetear contraseñas, editar o activar/desactivar una cuenta exige autoridad
  sobre el rol y alcance actuales del destinatario. Un administrador no puede
  tomar control de una cuenta superior mediante un restablecimiento de clave.

Reglas equivalentes al **editar un rol y su matriz de permisos**
(`RolController`), también en el servidor y dentro de una transacción:

- No se pueden **agregar a un rol permisos que el actor no posee**.
- `privilegios.otorgar_nacional` y demás privilegios especiales solo los concede
  el **superadministrador**.
- Volver **nacional** un rol exige autoridad expresa (`privilegios.otorgar_nacional`).
- Un usuario **no puede editar su propio rol** para aumentar sus privilegios.
- Los **roles de sistema** (`superadmin`, `es_sistema`) no se modifican.
- Tampoco se permite quitar permisos o desactivar un rol superior al del actor.
- Cada intento rechazado queda **auditado**.

Estas reglas están cubiertas por pruebas automatizadas (`PrivilegioAsignacionTest`
y `RolPermisoEdicionTest`; ver `PRUEBAS_FASE_0.md`).

`JerarquiaAdministrativaTest` añade comprobaciones de administración de cuentas
superiores y subordinadas. En vista nacional solo se autorizan consultas; para
operar sobre cuentas o documentos se debe seleccionar una sucursal.

## Cuenta inicial

El seeder crea una cuenta de administración (`SEED_ADMIN_EMAIL`, por defecto
`admin@lkw.local`). En desarrollo, si no se define `SEED_ADMIN_PASSWORD`, se
genera una contraseña aleatoria que se muestra **una sola vez** en consola. En
staging/producción `SEED_ADMIN_PASSWORD` es obligatoria. No hay contraseñas en
el repositorio.
