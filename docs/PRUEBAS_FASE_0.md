# Pruebas y estabilización — plataforma y Fase 1

## Cómo ejecutar

La evidencia de la implementación del cronograma de octubre está en
`EVIDENCIAS_TECNICAS_2026-10-20.md`. Las cifras de julio de este archivo son
históricas, no el estado actual de la suite.

### Controles añadidos en octubre de 2026

- `Feature/VistaNacionalTest`: elección expresa, consultas consolidadas de OS
  y proformas, bloqueo de escritura y revocación de alcance.
- `Feature/JerarquiaAdministrativaTest`: reset, activación, edición y roles
  frente a cuentas superiores; permite administrar cuentas subordinadas.
- `Unit/BackupArchivosTest`: respaldo/restauración de fotografías sintéticas
  en directorios temporales; rechazo de archivos alterados y destinos inseguros.

Estas pruebas usan SQLite en memoria o archivos sintéticos aislados. Las cifras
del apartado histórico siguiente corresponden únicamente al 28/07/2026 y no
representan el número actual de pruebas.

```bash
docker compose exec -T -e APP_ENV=testing -e DB_CONNECTION=sqlite \
  -e DB_DATABASE=:memory: -e SESSION_DRIVER=array -e CACHE_STORE=array \
  app vendor/bin/phpunit --filter 'VistaNacionalTest|JerarquiaAdministrativaTest|BackupArchivosTest'
```

### Suite completa

La suite rápida usa **SQLite en memoria** y la segunda suite usa una base
PostgreSQL exclusiva llamada `lkw_test`. Ninguna toca `sg_lkw`.

```bash
# Dentro del contenedor (o en un host con PHP 8.3 + composer install)
vendor/bin/phpunit -c phpunit.xml
vendor/bin/phpunit -c phpunit.pgsql.xml
```

## Resultado real

### SQLite en memoria — verificado el 28/07/2026
- Entorno: PHP 8.3, Laravel 11, SQLite en memoria.
- **111 pruebas, 639 aserciones, 0 fallos**.
- Incluye autenticación, aislamiento por sucursal, permisos, importación,
  proformas, OS editable, cierre, documento versionado, monitoreo e instalador.
- `vendor/bin/pint --test`: **119 archivos, sin observaciones**.
- Una base nueva aplica **22 migraciones** y crea 3 sucursales, 13 roles,
  permisos, parámetros de proforma y un administrador.

Comando (suite aislada dentro de Docker):

```bash
docker compose exec -e APP_ENV=testing -e DB_CONNECTION=sqlite \
  -e DB_DATABASE=:memory: -e SESSION_DRIVER=array -e CACHE_STORE=array \
  app vendor/bin/phpunit
```

### PostgreSQL `lkw_test` — verificado el 28/07/2026
La misma suite corre contra PostgreSQL con `phpunit.pgsql.xml`, que ahora
**hereda** host/usuario/contraseña del contenedor y **fuerza**
`DB_DATABASE=lkw_test` (nunca `sg_lkw`).

- **111 pruebas, 639 aserciones, 0 fallos** sobre PostgreSQL 16.

```bash
docker compose exec db createdb -U lkw lkw_test            # una vez
docker compose exec -e APP_ENV=testing -e DB_DATABASE=lkw_test \
  app vendor/bin/phpunit -c phpunit.pgsql.xml
```

Las migraciones portables (columnas string en vez de enum) están diseñadas para
funcionar igual en SQLite y PostgreSQL; si apareciera alguna diferencia real, se
corrige el código/migración sin debilitar las pruebas.

## Cobertura por archivo

| Archivo | Qué verifica |
|---|---|
| `Unit/UsuarioAutorizacionTest` (5) | Alcance por sucursal: local solo la suya, nacional las 3, sucursal adicional, cuenta desactivada sin permisos, sucursal inactiva no autorizada. |
| `Feature/InstalacionTest` (6) | Tablas base, 3 sucursales, roles, catálogo de permisos, admin con hash y cambio forzado, seeders idempotentes. |
| `Feature/InterfazTest` (6) | `/health`, redirección de `/`, render de login y recuperación, «Mi trabajo de hoy», API v1. |
| `Feature/AutenticacionTest` (9) | Login→selector, logout limpia sucursal, contraseña incorrecta auditada, cuenta desactivada, bloqueo tras 5 intentos, invalidación de sesión, registro cerrado, cambio obligatorio antes del selector, recuperación genérica. |
| `Feature/SucursalFlujoTest` (7) | Sin sucursal→selector, nacional elige 3, sin «todas», local solo la suya (otra = 403 auditado), persistencia, cambiar sucursal cambia lo visible, sucursal inactiva descartada. |
| `Feature/PermisosTest` (7) | Sin sesión→login, sin permiso→403 auditado, superadmin, granular, menú por permisos, roles ampliables, Gate dinámico. |
| `Feature/AdminUsuariosTest` (8) | Crear usa sucursal activa, no gestiona otra sucursal (404), cambio de rol con antes/después, desactivar impide login, no auto-desactivación, último superadmin protegido, reset, validación. |
| `Feature/PrivilegioAsignacionTest` (8) | Escalada de privilegios: no crear superadmin, no otorgar nacional, no asignar rol superior al propio ni inactivo, editar no escala, superadmin y autoridad expresa sí asignan lo permitido; todo auditado. |
| `Feature/PrivilegioAsignacionTest` (8) | Escalada al **asignar** rol/alcance a usuarios (UsuarioController): no crear superadmin, no otorgar nacional, no rol superior ni inactivo; todo auditado. |
| `Feature/RolPermisoEdicionTest` (6) | Escalada al **editar** roles (RolController): no agregar permisos que el actor no posee, no editar el propio rol para escalar, no volver nacional sin autoridad, privilegios especiales solo superadmin; superadmin sí edita lo autorizado; rechazos auditados. |
| `Feature/ImportacionLotesTest` (4) | Motor por array (lotes pequeños): deduplicación por hash, errores por fila, idempotencia, tipo sin importador marca fallido. |
| `Feature/ImportacionArchivoTest` (7, nuevas) | Motor por archivo (escalable): payload pequeño (solo ID), procesamiento por bloques desde `Storage::fake`, reanudación sin reprocesar, idempotencia, errores por fila, deduplicación por hash de archivo, borrado del temporal solo al completar. |
| `Feature/ImportacionMemoriaTest` (1, nueva) | 20.000 filas sintéticas con pico de memoria acotado (lectura por bloques, no proporcional al archivo). |
| `Feature/PaginacionUsuariosTest` (2) | La lista de usuarios (>15) renderiza la paginación propia (`vendor.pagination.lkw`): nav accesible, enlace a página 2 y «Anterior»/página activa en la segunda. |

## Qué se probó (checklist del alcance)

Usuarios provisionales, roles y permisos, jerarquías, separación entre
sucursales, accesos directos a rutas restringidas (403 auditado), manipulación
de identificadores/parámetros (404/403), recuperación de contraseña, cierre de
sesión, sesiones inválidas, intentos repetidos (bloqueo), importaciones por
lotes, integridad de la base (migraciones + restricciones) y línea base de
rendimiento local. La prueba de carga de 200 usuarios y el ensayo de
restauración en staging quedan **[PENDIENTE LKW]** por requerir infraestructura
(ver `DECISIONES_PENDIENTES_LKW.md`).

## Errores 403 sin bucles

La página de error calcula el destino según el estado real del usuario: sin
sesión → login; con sesión y sin sucursal → selector; con sesión y sucursal →
panel (que siempre renderiza, por lo que no vuelve a 403). Esto elimina los
bucles de redirección.

## Verificación en PostgreSQL

Para repetir la validación se incluye `phpunit.pgsql.xml` (base dedicada
`lkw_test`, nunca la de desarrollo):

```bash
docker compose exec -e APP_ENV=testing -e DB_DATABASE=lkw_test \
  app vendor/bin/phpunit -c phpunit.pgsql.xml
```
