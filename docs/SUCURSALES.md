# Sucursales y aislamiento

## Sucursales iniciales

| Código | Nombre | Ciudad |
|---|---|---|
| LPZ | LKW La Paz | La Paz |
| CBB | LKW Cochabamba | Cochabamba |
| SCZ | LKW Santa Cruz | Santa Cruz |

Dirección y teléfono reales quedan **[PENDIENTE LKW]**. Las sucursales se
gestionan desde Administración → Sucursales.

## Recorrido obligatorio

```
Login  →  Selección de sucursal  →  Espacio de trabajo de la sucursal elegida
```

Tras iniciar sesión, el middleware `RequiereSucursalActiva` obliga a elegir una
sucursal antes de entrar a cualquier ruta operativa. La sucursal activa se
guarda en la sesión del servidor (`sucursal_activa_id`) y se muestra siempre
visible en la interfaz.

## Reglas de acceso

- **Solo se muestran las sucursales autorizadas** para el usuario:
  - Perfiles **nacionales** (y superadministrador): las tres sucursales.
  - Perfiles **locales**: su sucursal principal más las adicionales asignadas.
- **Cambiar de sucursal** solo es posible entre las autorizadas; el cambio se
  valida en el servidor.
- **Vista nacional — solo consulta:** los perfiles nacionales pueden elegirla
  expresamente en el selector o en la barra superior. Consolida las sucursales
  activas autorizadas; consulta proformas, OS y usuarios según los permisos del
  rol. No permite crear, modificar, anular ni cerrar documentos. Para operar se
  debe elegir una sucursal concreta. No se concede acceso nacional a usuarios
  locales por usar una URL o enviar el contexto a mano.

## Aislamiento en el servidor

- El filtrado por sucursal ocurre **en el servidor**, no en la interfaz.
- Un usuario **no puede** ver otra sucursal manipulando la URL, los parámetros o
  el cuerpo de la petición: si la sucursal activa no está autorizada o quedó
  inactiva, se descarta y se vuelve a pedir; el acceso a datos de una sucursal
  ajena responde 403.
- Cada **intento de acceso indebido** se registra en la auditoría.

## Pruebas de aislamiento

La suite incluye pruebas que demuestran el aislamiento entre LPZ, CBB y SCZ:
selección obligatoria, que un perfil local solo ve su sucursal, que el intento
de operar sobre otra devuelve 403 auditado, que el cambio de sucursal cambia lo
visible y que una sucursal inactiva se descarta. Ver `PRUEBAS_FASE_0.md`
(`SucursalFlujoTest`, `UsuarioAutorizacionTest`, `AdminUsuariosTest`).

`VistaNacionalTest` cubre elección explícita, lecturas consolidadas, rechazo de
escrituras, contexto falsificado y retirada del alcance nacional.
