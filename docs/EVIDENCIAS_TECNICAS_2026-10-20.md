# Verificación del cronograma — 20/10/2026

Proyecto: SG-LKW. Entorno local Docker, PHP 8.3.35, Laravel 12.70.0 y
PostgreSQL 16. No se contrató ni publicó ningún servicio externo.

## Pruebas

| Control | Resultado |
|---|---|
| Suite completa SQLite, memoria | 230 pruebas, 1.422 comprobaciones; sin fallos. |
| Suite PostgreSQL, base exclusiva `lkw_test` | 230 pruebas, 1.422 comprobaciones; sin fallos. |
| Laravel Pint | 157 archivos; sin observaciones. |
| `composer validate --strict` | Válido. |
| `composer audit` y `composer audit --locked` | Sin avisos de vulnerabilidades conocidas. |
| `git diff --check` | Sin errores. |
| Compilación Blade | `view:cache` correcto. |

La primera pasada PostgreSQL tuvo una única discrepancia en el diagnóstico
del entorno: exigía SQLite incluso al usar la configuración PostgreSQL.
Se corrigió para admitir exclusivamente `sqlite/:memory:` o
`pgsql/lkw_test`. La barrera que impide probar sobre `sg_lkw` permanece activa.

Las suites se ejecutan secuencialmente porque comparten directorios temporales.
Los comandos reproducibles son:

```powershell
docker compose exec -T app vendor/bin/phpunit --no-progress
docker compose exec -T -e APP_ENV=testing -e DB_DATABASE=lkw_test app vendor/bin/phpunit -c phpunit.pgsql.xml --no-progress
docker compose exec -T app vendor/bin/pint --test
docker compose exec -T app composer validate --strict
docker compose exec -T app composer audit
```

## Migraciones y conservación de datos

Las migraciones 27–30 se probaron primero sobre una copia restaurada, y luego
se aplicaron con `php artisan migrate --force` a la instalación existente.
No se ejecutó `migrate:fresh`, no se sembraron usuarios y no se cambió ninguna
contraseña. Se conservaron 1 usuario, 4 proformas, 2 OS y 4 clientes Prueba.

## Respaldo y recuperación

- Respaldo de base: `backups/sg_lkw_cronograma_verificado_20261020.sql.gz`.
- SHA-256: `e441d55b647ee745a37765dda9ceea12ea8f213b8dad6afc1207385a3eba6f2e`.
- Restaurado con el script en la base nueva
  `sg_lkw_restore_test_20261020_verificado`.
- Conteos coincidentes: 1 usuario / 4 proformas / 2 OS / 30 migraciones.
- El respaldo privado `archivos_privados_20261020_051105_341.tar.gz` se extrajo
  en `backups/restauraciones/cronograma_20261020`; su archivo recuperado
  coincide por SHA-256 con el original.

El ensayo detectó que `pg_dump` 18 producía instrucciones incompatibles al
restaurar sobre PostgreSQL 16. La imagen ahora usa `postgresql16-client`
(16.15 en esta construcción). El respaldo incompatible del ensayo se retiró;
el archivo verificado anterior fue generado y restaurado con el cliente 16.

## Imagen y procesos

Se construyó la imagen sin dependencias de desarrollo y se inició un contenedor
temporal con `APP_ENV=production`, sin depuración, contra la copia restaurada.
Login y `/health/ready` respondieron 200. El contenedor temporal fue retirado.
Se verificó que la imagen no contiene `.env` ni archivos privados de desarrollo.

App, worker y scheduler usan Laravel 12.70.0. En la instalación local,
`/health/ready` y `/health/worker` respondieron correctamente y no se encontraron
trabajos fallidos. La configuración productiva de Compose se validó sin publicar
puertos en internet ni contratar servicios.

Tras reconstruir la imagen final se recrearon app, worker, scheduler, base y
Mailpit conservando los volúmenes. App y procesos de fondo quedaron activos sin
reinicios; login respondió 200 y ambos controles de salud respondieron `ok`.
Los puertos de desarrollo están limitados a `127.0.0.1`. El cliente de respaldo
de la app activa también reporta PostgreSQL 16.15.

## Límites de esta verificación

No equivale a aceptación de LKW, auditoría de penetración externa, ensayo de
carga con volumen representativo ni prueba en la infraestructura definitiva.
Usuarios reales, matriz final de permisos, parámetros y fórmula económica,
aceptación remota, servicios externos y UAT continúan requiriendo confirmación.
No se implementaron almacén, compras/logística ni facturación fiscal.
