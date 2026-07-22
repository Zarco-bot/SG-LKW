# Despliegue — Sistema de Gestion LKW (Fase 0)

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

## Variables de produccion (minimas)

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
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SEED_ADMIN_EMAIL=<correo real>
SEED_ADMIN_PASSWORD=<contrasena fuerte de un solo uso>
MAIL_MAILER=smtp                          # datos SMTP de LKW [PENDIENTE]
FILESYSTEM_DISK=s3                         # credenciales cloud [PENDIENTE]
```

## Pasos (cualquier proveedor)

1. Crear la BD PostgreSQL gestionada con copias automaticas diarias.
2. Construir la imagen: `docker build -t sg-lkw .` (o el buildpack del proveedor).
3. Definir las variables de entorno (seccion anterior).
4. Ejecutar una vez, como paso de despliegue:
   ```bash
   php artisan migrate --force
   php artisan db:seed --force        # con SEED_ADMIN_* ya definidos
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```
5. Verificar `https://<dominio>/health` (200) y `/health/ready` (200 = app + BD).
6. Entrar con la cuenta admin, cambiar la contrasena, crear las cuentas reales.
7. Configurar monitoreo (seccion Monitoreo).

## Configuracion de produccion escalable (`docker-compose.prod.yml`)

Se incluye una configuracion de produccion **separada** (no reemplaza la de
desarrollo), pensada para crecer. Diferencias: imagen **inmutable** (`APP_IMAGE`)
sin bind mount, PostgreSQL y S3 **externos**, **sin `container_name`** (permite
replicas), puerto solo interno (detras de proxy/balanceador con TLS),
`APP_DEBUG=false`, cookies seguras, `LOG_CHANNEL=stderr`, healthcheck contra
`/health/ready` y `restart: unless-stopped`. Secretos solo por variables
(`.env.production`, fuera de Git).

```bash
docker compose -f docker-compose.prod.yml config          # validar
docker compose -f docker-compose.prod.yml --profile tools run --rm migrate   # migraciones (paso controlado)
docker compose -f docker-compose.prod.yml up -d           # levantar
docker compose -f docker-compose.prod.yml up -d --scale app=3 --scale worker=4   # escalar
```

**Las migraciones NO corren en el arranque de cada replica**: se ejecutan una
sola vez con el servicio `migrate` (profile `tools`) antes de conmutar el trafico.

### Actualizacion y reversion (con imagen inmutable)
- **Actualizar:** construir y etiquetar la imagen (`sg-lkw:<version>`), publicar,
  correr `migrate` (paso controlado, migraciones no destructivas), y recrear las
  replicas con la nueva `APP_IMAGE`.
- **Reversion:** volver `APP_IMAGE` a la etiqueta estable anterior y recrear; si
  una migracion daño datos, restaurar el ultimo respaldo (ver
  `BACKUP_Y_RESTAURACION.md`). Por eso: respaldo **antes** de cada despliegue.

## Comparacion de proveedores

| | Render | DigitalOcean App Platform / Droplet | AWS (Lightsail/ECS + RDS) |
|---|---|---|---|
| Simplicidad (1 persona) | Muy alta | Alta | Media |
| PostgreSQL gestionado | Si | Si | RDS |
| HTTPS automatico | Si | Si (App Platform) | Config (ALB/ACM) |
| Escalado | Sencillo | Sencillo | Amplio |
| Costo inicial | Bajo | Bajo/Medio | Medio |

Recomendacion para empezar: **Render o DigitalOcean App Platform** por simplicidad
para un solo desarrollador; migrable a AWS si el crecimiento lo exige. La eleccion
y el costo los decide LKW (ver `DECISIONES_PENDIENTES_LKW.md`).

## Actualizacion y reversion a una version estable

- **Actualizar:** etiquetar la version (`git tag vX.Y`), construir la imagen,
  aplicar `php artisan migrate --force` y cachear config/rutas/vistas. Mantener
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
- `GET /health` conectado a un monitor externo (UptimeRobot u otro [PENDIENTE]).
- `LOG_CHANNEL=daily`, `LOG_LEVEL=warning` en produccion; sin datos sensibles.
- Auditoria funcional en Administracion > Auditoria.
