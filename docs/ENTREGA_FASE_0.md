# Entrega de la Fase 0 — SG-LKW

## Qué se entrega

Una **plataforma base operativa** del Sistema de Gestión LKW, en carpeta
independiente `C:\Users\Zzzar\Documents\SG-LKW`, con repositorio Git y Docker
propios. Incluye autenticación, usuarios/roles/permisos configurables con
verificación en el servidor, flujo obligatorio de sucursal con aislamiento,
auditoría, administración, cimientos de datos e importación por lotes, pruebas y
documentación. **No** incluye los módulos de negocio (taller, proformas, almacén,
contabilidad, RRHH, estadísticas, IA); aparecen solo como accesos deshabilitados.

## Criterios de aceptación

| # | Criterio | Estado |
|---|---|---|
| 1 | Proyecto en `C:\Users\Zzzar\Documents\SG-LKW` | ✅ |
| 2 | No depende del proyecto anterior | ✅ (copia limpia, Git/Docker propios) |
| 3 | Se levanta desde cero siguiendo el README | ✅ (documentado y probado local) |
| 4 | Docker Compose sin errores | ✅ `app`, `db`, `mailpit` levantados · worker corregido (pendiente reverificar) |
| 5 | Laravel conecta con PostgreSQL | ✅ 12 migraciones aplicadas en PostgreSQL local |
| 6 | Migraciones y seeders en base vacía | ✅ `migrate:fresh --seed` limpio |
| 7 | Login funciona | ✅ cubierto por pruebas + comprobado manualmente |
| 8 | Selección de sucursal obligatoria tras login | ✅ |
| 9 | LPZ, CBB, SCZ configuradas | ✅ |
| 10 | Usuarios ven solo sucursales autorizadas | ✅ |
| 11 | Permisos aplicados en el servidor | ✅ |
| 12 | Pruebas de aislamiento entre sucursales | ✅ |
| 13 | Administración de usuarios/roles/permisos | ✅ |
| 14 | Errores 403 sin bucles | ✅ (destino según estado) |
| 15 | Pruebas automatizadas pasan | ✅ 68/68 en SQLite (243 aserciones) · PG pendiente |
| 16 | Documentación completa | ✅ (esta carpeta `docs/`) |
| 17 | Proyecto anterior intacto | ✅ (no se tocó `lkw-app-v2`) |

Los puntos 4 y 5 requieren Docker/PostgreSQL en la máquina del usuario y no
pudieron ejecutarse en el entorno de construcción; la configuración está lista y
los comandos exactos están en el README y en `PRUEBAS_FASE_0.md`.

## Estado real (clasificación)

**La Fase 0 NO está terminada.** Estado honesto por categoría:

**Base implementada** (código presente en el repositorio)
: Autenticación, usuarios/roles/permisos configurables con verificación
  server-side (incluida la anti-escalada al asignar y al editar roles), flujo de
  sucursal con aislamiento, auditoría, administración, 403 sin bucles, motor de
  importación por lotes + worker de colas, Docker (app/PostgreSQL/Mailpit/worker),
  contraseña local consistente.

**Verificado localmente** (ejecutado en el entorno del usuario, con resultado real)
: **SQLite:** `php artisan test` → **68 pruebas, 243 aserciones, 0 fallos**.
  **Pint:** `vendor/bin/pint --test` → **75 archivos, sin observaciones**.
  **Docker/PostgreSQL:** `app`, `db` y `mailpit` levantados; la app abre en
  `http://localhost:8080`; las **12 migraciones** aplicadas en la base local
  PostgreSQL; **login comprobado manualmente**.

**Corregido, pendiente de verificar** (arreglado en esta iteración, falta reejecutar)
: **Worker de colas** — causa raíz del error `CollisionServiceProvider not found`
  resuelta separando `bootstrap/cache` por contenedor (volumen anónimo). Debe
  confirmarse con `docker compose up -d --build`, `docker compose ps` (worker en
  `Up`) y `docker compose logs worker` (sin el error). **Aún no se declara
  funcionando** hasta esa verificación.

**Implementado, pendiente de ejecutar** (necesita PostgreSQL/tarea en cola)
: Suite completa contra **PostgreSQL `lkw_test`** (`phpunit.pgsql.xml`, ahora con
  conexión heredada del contenedor); procesamiento real de una tarea en la cola;
  **ensayo de respaldo→restauración** en base temporal (`sg_lkw_restore_test`).
  Comandos exactos en el README, `PRUEBAS_FASE_0.md` y `BACKUP_Y_RESTAURACION.md`.

**Pendiente de LKW** (información, aprobación o presupuesto)
: Servidor de producción, dominio y HTTPS, acceso real desde las tres ciudades,
  SMTP real, importación del archivo definitivo, **vista nacional** (mientras no
  se apruebe), prueba de carga de 200 usuarios, restauración en staging,
  monitoreo, RPO/RTO. Ver `DECISIONES_PENDIENTES_LKW.md`.

**Pendiente para cerrar la Fase 0**
: Verificar el worker tras el arreglo, correr la suite en PostgreSQL, ensayo real
  de restauración, aprobar la matriz de roles, UAT con las 3 sucursales y
  aceptación formal del cliente.

## Resultado de pruebas

- **SQLite** (`php artisan test`): **68 pruebas, 243 aserciones, 0 fallos**.
- **Pint** (`vendor/bin/pint --test`): **75 archivos**, sin observaciones.
- **PostgreSQL** (`phpunit.pgsql.xml`, base `lkw_test`): pendiente de ejecutar
  con el comando documentado (no se declara resultado sin haberlo corrido).
- `migrate:fresh --seed` sobre base vacía: 12 migraciones + 4 seeders.

## Cómo levantarlo (resumen)

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan optimize:clear
docker compose exec app php artisan migrate --seed
docker compose ps            # app, db, mailpit deben quedar "Up"; verifica tambien el worker
# App en http://localhost:8080 · Mailpit en http://localhost:8025
```

Detalle completo en el `README.md`.

## Pendiente de LKW

Cloud, dominio/HTTPS, SMTP, S3, monitoreo, RPO/RTO, aprobación de la matriz de
roles, archivo definitivo de datos, prueba de 200 usuarios, ensayo de
restauración, UAT con las 3 sucursales y aceptación formal. Detalle en
`DECISIONES_PENDIENTES_LKW.md`. Mientras sigan abiertos, la Fase 0 está
**entregada para validación**, no cerrada.
