# Preparación de despliegue — SG-LKW

Deja el proyecto listo para publicarse. No contrata ni activa servicios: la
eleccion y el pago del proveedor, dominio y SMTP corresponden a LKW
(ver `DECISIONES_PENDIENTES_LKW.md`).

## Entornos

| Entorno | Base de datos | Uso |
|---|---|---|
| Desarrollo | PostgreSQL local (Docker) | Programar y probar |
| Pruebas (CI) | SQLite en memoria + PostgreSQL en CI | `php artisan test`, migraciones |
| Staging | PostgreSQL gestionada propia | LKW revisa y acepta; carga 200 usuarios |
| Produccion | PostgreSQL gestionada + respaldos | Operacion real |

Cada entorno tiene su propio `.env` con credenciales y base distintas.

## Variables mínimas de producción

```env
APP_ENV=production
APP_DEBUG=false
APP_KEY=<php artisan key:generate --show>
APP_URL=https://<dominio-LKW>            # [PENDIENTE LKW]
DB_CONNECTION=pgsql
DB_HOST=<host BD gestionada>
DB_DATABASE=sg_lkw
DB_USERNAME=<usuario>
DB_PASSWORD=<contrasena fuerte>          # solo en el panel del proveedor
DB_SSLMODE=require
TRUSTED_PROXIES=<IP-o-rango-del-proxy>
SESSION_DRIVER=database
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
MAIL_MAILER=smtp                         # datos SMTP de LKW [PENDIENTE]
FILESYSTEM_DISK=local                    # inicio: una app y un worker en un host
IMPORTACION_DISCO=importaciones
```

`SEED_ADMIN_EMAIL` y `SEED_ADMIN_PASSWORD` se agregan temporalmente solo para
la primera instalación y se retiran después. La plantilla completa está en
`.env.production.example`.

## Primera instalación

1. Contratar PostgreSQL gestionado y crear una base vacía con TLS.
2. Construir/publicar una imagen con una etiqueta o digest inmutable.
3. Copiar `.env.production.example` como `.env.production`, fuera de Git.
4. Definir temporalmente un correo y una contraseña fuerte para el administrador.
5. Validar e inicializar:

```bash
docker compose --env-file .env.production -f docker-compose.prod.yml config
docker compose --env-file .env.production -f docker-compose.prod.yml \
  --profile tools run --rm bootstrap-inicial
```

El comando `lkw:bootstrap-inicial` migra y crea sucursales, permisos, roles,
parámetros y administrador. Se niega a sembrar una base que ya contenga datos.
Después se eliminan `SEED_ADMIN_*` del entorno y el administrador cambia su
contraseña al ingresar.

6. Levantar y comprobar:

```bash
docker compose --env-file .env.production -f docker-compose.prod.yml up -d
curl -f https://<dominio>/health/ready
curl -f https://<dominio>/health/worker
```

## Actualizaciones

Nunca se vuelve a ejecutar `db:seed` sobre una instalación operativa. Los roles
y permisos pueden haber sido personalizados por LKW.

```bash
docker compose --env-file .env.production -f docker-compose.prod.yml \
  --profile tools run --rm migrate
docker compose --env-file .env.production -f docker-compose.prod.yml up -d
```

Respaldar antes, ejecutar migraciones una sola vez y conservar la imagen anterior
para una reversión. Si una migración dañó datos, restaurar en una base nueva y
seguir el procedimiento de `BACKUP_Y_RESTAURACION.md`.

## Configuracion de produccion escalable (`docker-compose.prod.yml`)

Se incluye una configuración de producción **separada**. Usa una imagen
**inmutable** (`APP_IMAGE`) sin bind mount, PostgreSQL externo, puerto solo
interno detrás de un proxy con TLS,
`APP_DEBUG=false`, cookies seguras, `LOG_CHANNEL=stderr`, healthcheck contra
`/health/ready` y `restart: unless-stopped`. Secretos solo por variables
(`.env.production`, fuera de Git).

```bash
docker compose --env-file .env.production -f docker-compose.prod.yml config
docker compose --env-file .env.production -f docker-compose.prod.yml up -d
```

El inicio aprobado es **una app, un worker y un scheduler en un solo host**, con
un volumen privado compartido para importaciones y un volumen persistente para
las evidencias y miniaturas de las OS. Respaldar ambos junto con PostgreSQL
(ver `BACKUP_Y_RESTAURACION.md`). No se debe aumentar el número
de réplicas ni repartirlas entre hosts hasta instalar el adaptador S3 de Laravel
y probar almacenamiento compartido. S3 está preparado como evolución, no
contratado ni habilitado.

### Actualizacion y reversion (con imagen inmutable)
- **Actualizar:** construir y etiquetar la imagen (`sg-lkw:<version>`), publicar,
  correr `migrate` (paso controlado, migraciones no destructivas), y recrear las
  replicas con la nueva `APP_IMAGE`.
- **Reversion:** volver `APP_IMAGE` a la etiqueta estable anterior y recrear; si
  una migracion daño datos, restaurar el ultimo respaldo (ver
  `BACKUP_Y_RESTAURACION.md`). Por eso: respaldo **antes** de cada despliegue.

## Opciones de servicios (sin contratar)

La comparación vigente, los precios consultados y la recomendación inicial están
en `MONITOREO_Y_SERVICIOS_EXTERNOS.md`. LKW debe confirmar proveedor, dominio,
retención, buzones y presupuesto antes de cualquier contratación.

## Actualizacion y reversion a una version estable

- **Actualizar:** etiquetar la versión (`git tag vX.Y`), construir la imagen,
  aplicar el servicio `migrate`; el contenedor cachea configuración y vistas.
  Las rutas de salud usan closures y por eso se mantienen sin `route:cache`.
  Mantener
  compatibilidad de migraciones (no destructivas) para poder revertir.
- **Reversion:** volver a la imagen/etiqueta anterior estable y, si una migracion
  rompio datos, restaurar el ultimo respaldo (ver `BACKUP_Y_RESTAURACION.md`).
  Por eso se recomienda respaldo **antes** de cada despliegue.
- Registrar cada despliegue (version, fecha, responsable) para trazabilidad.

## HTTPS
- Render/App Platform emiten el certificado al conectar el dominio (CNAME).
- En un VPS: Nginx + Let's Encrypt (`certbot`).
- Con `SESSION_SECURE_COOKIE=true` y `TrustProxies` (incluido) el trafico va cifrado.

## Dimensionamiento para 200 usuarios
- La imagen usa **PHP-FPM (multi-worker) + Nginx + opcache/JIT**, no el servidor
  de desarrollo mono-proceso. Punto de partida: 1–2 vCPU / 2 GB + BD gestionada 1 GB.
- El objetivo de 200 concurrentes se valida en staging con `scripts/k6/carga.js`
  (ver `PRUEBAS_FASE_0.md`). No se afirma soportado hasta ejecutar esa prueba.

## Monitoreo y logs
- `/health/ready` para aplicación + base de datos.
- `/health/worker` para actividad del proceso en segundo plano.
- `LOG_CHANNEL=stderr`, `LOG_LEVEL=warning` para que el host recolecte los logs.
- Auditoría funcional en Administración > Auditoría.
- Alertas, heartbeat de respaldo y retención: ver
  `MONITOREO_Y_SERVICIOS_EXTERNOS.md`.
