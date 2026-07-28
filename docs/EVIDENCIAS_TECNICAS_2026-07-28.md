# Evidencias técnicas — 28/07/2026

Esta hoja registra lo ejecutado después de integrar el cierre de la Fase 1. No
incluye credenciales ni datos personales.

## Pruebas automatizadas

| Verificación | Resultado |
|---|---|
| PHPUnit · SQLite en memoria | 111 pruebas · 639 aserciones · 0 fallos |
| PHPUnit · PostgreSQL 16 (`lkw_test`) | 111 pruebas · 639 aserciones · 0 fallos |
| Laravel Pint | 119 archivos · sin observaciones |
| `composer validate --strict` | `composer.json` y `composer.lock` válidos |
| `git diff --check` | Sin espacios o finales de línea inválidos |

La barrera de `Tests\TestCase` impide ejecutar cualquier prueba con
`APP_ENV=testing` contra una base PostgreSQL cuyo nombre no contenga `test`, o
contra SQLite fuera de memoria/archivo de prueba. El comando PostgreSQL debe
pasar `-e DB_DATABASE=lkw_test` de forma explícita.

Durante el endurecimiento se comprobó que Docker podía conservar
`DB_DATABASE=sg_lkw` por encima del XML de PHPUnit. Una corrida previa resembró
la base local de desarrollo. Se detuvieron los servicios, se restauró el respaldo
verificado de las 02:00 y se conservaron las bases afectadas con nombres
`*_accidental_*` para revisión. La corrida final sobre `lkw_test` dejó intacta la
cuenta local original (fecha de creación 01:32) y motivó la barrera global que
ahora aborta antes de cualquier consulta.

Las dos suites se ejecutaron de forma secuencial para que las pruebas de
importación no compartieran archivos temporales al mismo tiempo.

`composer audit` no se ejecutó porque consulta un servicio público y requiere
autorización de red. Queda como verificación externa pendiente, no como una
afirmación de ausencia de vulnerabilidades.

## Contenedores y monitoreo

- Imagen local `sg-lkw-app:local` reconstruida desde el código actual.
- Arranque efímero en `APP_ENV=production`: correcto, `APP_DEBUG=false`,
  configuración y vistas cacheadas, rutas sin cachear por el uso deliberado de
  closures en los endpoints de salud.
- `app`, `worker` y `scheduler`: activos.
- `worker` y `scheduler`: `uid=82(www-data)`, sin ejecución como root.
- Cola: sin trabajos fallidos; el job de prueba generó el latido esperado.
- `/health/ready`: HTTP 200, `{"estado":"ok","bd":"ok"}`, sin `Set-Cookie`.
- `/health/worker`: HTTP 200, worker activo, sin `Set-Cookie`.
- `docker-compose.prod.yml`: validado con `.env.production.example`.

## PostgreSQL, respaldo y recuperación

Ensayo realizado con la base local y restauración en una base diferente:

| Dato | Evidencia |
|---|---|
| Archivo | `sg_lkw_verificacion_20260728_020006.sql.gz` |
| Tamaño | 10.552 bytes |
| SHA-256 | `AE7CB01BB4171B1778973E1406C14C98B0AE0E038EDE4A307595315D738427F7` |
| Base restaurada | `sg_lkw_restore_20260728_020006` |
| Original | 22 migraciones · 0 OS · 0 proformas · 3 sucursales · 1 usuario |
| Restaurada | 22 migraciones · 0 OS · 0 proformas · 3 sucursales · 1 usuario |
| Resultado | Conteos coincidentes; la base original permaneció separada |

La restauración local demuestra el procedimiento técnico. Antes del uso real se
debe repetir en staging con datos representativos y con los objetivos RPO/RTO
aprobados por LKW.

## Alcance de esta evidencia

Estas verificaciones respaldan el funcionamiento local y la preparación técnica.
No sustituyen la UAT de LKW, una prueba de carga representativa ni la validación
del proveedor cloud, dominio, correo y almacenamiento que todavía no se han
contratado.
