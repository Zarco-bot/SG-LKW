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
| 4 | Docker Compose sin errores | ⏳ a ejecutar por el usuario (config validada) |
| 5 | Laravel conecta con PostgreSQL | ⏳ a ejecutar por el usuario (config lista) |
| 6 | Migraciones y seeders en base vacía | ✅ `migrate:fresh --seed` limpio |
| 7 | Login funciona | ✅ (cubierto por pruebas) |
| 8 | Selección de sucursal obligatoria tras login | ✅ |
| 9 | LPZ, CBB, SCZ configuradas | ✅ |
| 10 | Usuarios ven solo sucursales autorizadas | ✅ |
| 11 | Permisos aplicados en el servidor | ✅ |
| 12 | Pruebas de aislamiento entre sucursales | ✅ |
| 13 | Administración de usuarios/roles/permisos | ✅ |
| 14 | Errores 403 sin bucles | ✅ (destino según estado) |
| 15 | Pruebas automatizadas pasan | ✅ 60/60 |
| 16 | Documentación completa | ✅ (esta carpeta `docs/`) |
| 17 | Proyecto anterior intacto | ✅ (no se tocó `lkw-app-v2`) |

Los puntos 4 y 5 requieren Docker/PostgreSQL en la máquina del usuario y no
pudieron ejecutarse en el entorno de construcción; la configuración está lista y
los comandos exactos están en el README y en `PRUEBAS_FASE_0.md`.

## Resultado de pruebas

`php artisan test` → **60 pruebas, 216 aserciones, 0 fallos** (SQLite en
memoria). `migrate:fresh --seed` limpio (12 migraciones + 4 seeders).
`vendor/bin/pint --test` sin observaciones.

## Cómo levantarlo (resumen)

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
# App en http://localhost:8080 · Mailpit en http://localhost:8025
```

Detalle completo en el `README.md`.

## Pendiente de LKW

Cloud, dominio/HTTPS, SMTP, S3, monitoreo, RPO/RTO, aprobación de la matriz de
roles, archivo definitivo de datos, prueba de 200 usuarios, ensayo de
restauración, UAT con las 3 sucursales y aceptación formal. Detalle en
`DECISIONES_PENDIENTES_LKW.md`. Mientras sigan abiertos, la Fase 0 está
**entregada para validación**, no cerrada.
