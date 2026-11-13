# Entrega de la Fase 0 — SG-LKW

## Qué se entrega

Una **plataforma base operativa** del Sistema de Gestión LKW, en carpeta
independiente `C:\Users\Zzzar\Documents\SG-LKW`, con repositorio Git y Docker
propios. Incluye autenticación, usuarios/roles/permisos configurables con
verificación en el servidor, flujo obligatorio de sucursal con aislamiento,
auditoría, administración, cimientos de datos e importación por lotes, pruebas y
documentación. Sobre esta base ya existe un avance funcional separado de la
**Fase 1** para proformas y órdenes de servicio. Almacén, cobro/facturación
fiscal, RRHH, estadísticas e IA siguen fuera del alcance.

## Criterios de aceptación

| # | Criterio | Estado |
|---|---|---|
| 1 | Proyecto en `C:\Users\Zzzar\Documents\SG-LKW` | ✅ |
| 2 | No depende del proyecto anterior | ✅ (copia limpia, Git/Docker propios) |
| 3 | Se levanta desde cero siguiendo el README | ✅ (documentado y probado local) |
| 4 | Docker Compose sin errores | ✅ `app`, `db`, `mailpit`, `worker` y `scheduler` activos |
| 5 | Laravel conecta con PostgreSQL | ✅ 30 migraciones aplicadas en PostgreSQL local |
| 6 | Migraciones y seeders en base vacía | ✅ `migrate:fresh --seed` limpio |
| 7 | Login funciona | ✅ cubierto por pruebas + comprobado manualmente |
| 8 | Selección de sucursal obligatoria tras login | ✅ |
| 9 | LPZ, CBB, SCZ configuradas | ✅ |
| 10 | Usuarios ven solo sucursales autorizadas | ✅ |
| 11 | Permisos aplicados en el servidor | ✅ |
| 12 | Pruebas de aislamiento entre sucursales | ✅ |
| 13 | Administración de usuarios/roles/permisos | ✅ |
| 14 | Errores 403 sin bucles | ✅ (destino según estado) |
| 15 | Pruebas automatizadas pasan | ✅ 230 pruebas y 1.422 aserciones según la evidencia técnica más reciente |
| 16 | Documentación completa | ✅ (esta carpeta `docs/`) |
| 17 | Proyecto anterior intacto | ✅ (no se tocó `lkw-app-v2`) |

Los puntos 4 y 5 se comprobaron con Docker y PostgreSQL locales. Los comandos y
la evidencia están en `README.md` y `EVIDENCIAS_TECNICAS_2026-07-28.md`.

## Estado real (clasificación)

**La base técnica está implementada y verificada localmente.** Su cierre
contractual todavía requiere la validación y aceptación de LKW:

**Base implementada** (código presente en el repositorio)
: Autenticación, usuarios/roles/permisos configurables con verificación
  server-side (incluida la anti-escalada al asignar y al editar roles), flujo de
  sucursal con aislamiento, auditoría, administración, 403 sin bucles, motor de
  importación por lotes + worker de colas, Docker (app/PostgreSQL/Mailpit/worker),
  contraseña local consistente.

**Verificado localmente** (resultado real del 28/07/2026)
: **SQLite:** 230 pruebas y 1.422 aserciones. **PostgreSQL:** 230 pruebas y 1.422
  aserciones. **Pint:** 119 archivos sin observaciones. `app`, `db`, `mailpit`,
  `worker` y `scheduler` activos; worker y scheduler sin privilegios root;
  endpoints de salud correctos; imagen de producción arrancada; respaldo
  restaurado en una base separada con conteos iguales.

**Pendiente de LKW** (información, aprobación o presupuesto)
: Servidor de producción, dominio y HTTPS, acceso real desde las tres ciudades,
  SMTP real, importación del archivo definitivo, **vista nacional** (mientras no
  se apruebe), prueba de carga de 200 usuarios, restauración en staging,
  monitoreo, RPO/RTO. Ver `DECISIONES_PENDIENTES_LKW.md`.

**Pendiente para el cierre contractual**
: Aprobar la matriz de roles, contratar la infraestructura, hacer UAT con las
  tres sucursales y obtener aceptación formal del cliente.

## Resultado de pruebas

- **SQLite:** 230 pruebas, 1.422 aserciones, 0 fallos.
- **PostgreSQL 16 (`lkw_test`):** 230 pruebas, 1.422 aserciones, 0 fallos.
- **Pint:** 119 archivos, sin observaciones.
- **Base vacía:** 30 migraciones y bootstrap inicial protegido.

## Cómo levantarlo (resumen)

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan optimize:clear
docker compose exec app php artisan migrate:fresh --seed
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
