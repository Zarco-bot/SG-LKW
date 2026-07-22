# Pruebas y estabilización — Fase 0

## Cómo ejecutar

Las pruebas usan **SQLite en memoria** (configurado en `phpunit.xml` con
`force="true"` para que nunca toquen la base de desarrollo). No requieren
PostgreSQL.

```bash
# Dentro del contenedor (o en un host con PHP 8.3 + composer install)
php artisan test
# o
vendor/bin/phpunit
```

## Resultado real

### SQLite en memoria (suite rápida) — confirmado (68) + escalabilidad (nuevas, sin ejecutar)
- Entorno: PHP 8.3, Laravel 11, SQLite en memoria.
- **68 pruebas, 243 aserciones, 0 fallos** confirmadas antes de esta iteración.
- **Nuevas de escalabilidad de importación** (`ImportacionArchivoTest`,
  `ImportacionMemoriaTest`): **añadidas pero NO ejecutadas** en este entorno de
  construcción (sin PHP/Docker). Se validaron de forma estática (balance de
  llaves/paréntesis, imports). Deben correrse con el comando de abajo para
  confirmarlas; la migración `..._000013` añade columnas a `lotes_importacion`.
- `vendor/bin/pint --test`: **75 archivos** (antes de esta iteración). Los
  archivos nuevos deben pasar Pint también al ejecutarlo.
- `migrate:fresh --seed` sobre una base vacía: **13 migraciones** + 4 seeders
  (3 sucursales, 13 roles —12 activos + 1 inactivo—, 13 permisos, 1 admin).

Comando (suite aislada dentro de Docker):

```bash
docker compose exec -e APP_ENV=testing -e DB_CONNECTION=sqlite \
  -e DB_DATABASE=:memory: -e SESSION_DRIVER=array -e CACHE_STORE=array \
  app vendor/bin/phpunit
```

### PostgreSQL `lkw_test` (motor real) — pendiente de ejecutar
La misma suite corre contra PostgreSQL con `phpunit.pgsql.xml`, que ahora
**hereda** host/usuario/contraseña del contenedor y **fuerza**
`DB_DATABASE=lkw_test` (nunca `sg_lkw`). No se declara resultado hasta correrlo:

```bash
docker compose exec db createdb -U lkw lkw_test            # una vez
docker compose exec -e APP_ENV=testing app vendor/bin/phpunit -c phpunit.pgsql.xml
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

## Verificación en PostgreSQL (pendiente de ejecutar por el usuario)

La suite corre en SQLite. Para validar además en PostgreSQL se incluye
`phpunit.pgsql.xml` (base dedicada `lkw_test`, nunca la de desarrollo):

```bash
docker compose exec app bash -lc 'createdb -h db -U lkw lkw_test 2>/dev/null; \
  vendor/bin/phpunit -c phpunit.pgsql.xml'
```
