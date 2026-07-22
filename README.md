# Sistema de Gestión LKW Bolivia — SG-LKW (Fase 0)

Plataforma base (segura y multi-sucursal) sobre la que se construirán las fases
siguientes del Sistema de Gestión de LKW Bolivia (talleres de La Paz, Cochabamba
y Santa Cruz).

**Esta entrega es solo la Fase 0**: arquitectura, base de datos inicial,
autenticación, selección obligatoria de sucursal, aislamiento por sucursal,
roles y permisos dinámicos, administración, auditoría, motor de importación por
lotes, interfaz base, pruebas e infraestructura documentada. **No incluye** los
módulos de taller, proformas, almacén, contabilidad, RRHH ni reportes (aparecen
como accesos deshabilitados).

## Tecnologías

| Capa | Tecnología |
|---|---|
| Backend | PHP 8.3 · Laravel 11 (monolito modular, MVC) |
| Base de datos | PostgreSQL 16 (producción/dev) · SQLite en memoria (pruebas) |
| Interfaz | Blade + sistema visual propio (`public/css/lkw.css`, sin CDN) |
| Autenticación | Sesiones + CSRF + cookies HttpOnly/SameSite |
| Contenedores | Docker Compose — proyecto `sg-lkw` (app + PostgreSQL + Mailpit) |
| Pruebas | PHPUnit · Laravel Pint |

Justificación del stack: `docs/HERRAMIENTAS.md` · Arquitectura: `docs/ARQUITECTURA.md`.

## Requisitos

- Docker Desktop (recomendado), **o** PHP 8.3 + Composer 2 + PostgreSQL 16.
- Extensiones PHP: `pdo_pgsql`, `pdo_sqlite`, `mbstring`, `dom`, `openssl`,
  `tokenizer`, `intl`, `bcmath`, `zip`.

## Levantar el proyecto desde cero (con Docker, recomendado)

```bash
# 1. Variables de entorno. El .env.example trae una contrasena SOLO para
#    desarrollo local (DB_PASSWORD=sg_lkw_local_dev), la MISMA que usa el
#    contenedor de PostgreSQL. No es apta para produccion.
cp .env.example .env

# 2. Construir y levantar contenedores (app + PostgreSQL + Mailpit + worker)
docker compose up -d --build

# 3. Dependencias (incluye las de desarrollo, para poder correr pruebas)
docker compose exec app composer install

# 4. Clave de la aplicacion (ANTES de cualquier cacheo de configuracion)
docker compose exec app php artisan key:generate

# 5. Migraciones + datos iniciales (base vacia)
docker compose exec app php artisan migrate --seed

# 6. Limpiar caches para que se lea el .env actual (clave y credenciales)
docker compose exec app php artisan optimize:clear

# 7. Pruebas (suite AISLADA; ver la nota mas abajo)
docker compose exec \
  -e APP_ENV=testing -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: \
  -e SESSION_DRIVER=array -e CACHE_STORE=array \
  app vendor/bin/phpunit
```

> **PowerShell (Windows):** los comandos `docker compose ...` son idénticos. Solo
> cambia la copia del archivo: usa `Copy-Item .env.example .env` en lugar de `cp`.
> Cada comando va en una sola línea (sin continuaciones).

> **`.env` ya incluido:** este proyecto trae un `.env` local listo para
> desarrollo (fuera de Git, con `APP_KEY` y la contraseña local). Si partes de
> cero en otra máquina, haz el paso 1 y el paso 4.

- Aplicación: **http://localhost:8080**
- Correos de prueba (Mailpit): **http://localhost:8025**
- Salud: **http://localhost:8080/health**
- PostgreSQL en el host: puerto **5433** (dentro de Docker, `db:5432`).
- **Worker de colas** (`sg-lkw-worker`): procesa los jobs en segundo plano;
  compruébalo con `docker compose ps` (estado `running`) y con
  `docker compose logs worker`.

El nombre de proyecto Docker es **`sg-lkw`** (contenedores `sg-lkw-*`, volumen
`sg-lkw_pgdata`): no choca con proyectos anteriores. El orden importa: `key:generate`
va **antes** de cualquier `config:cache`; en desarrollo el contenedor no cachea la
configuración (lee el `.env` en cada arranque).

## Levantar sin Docker

```bash
composer install
cp .env.example .env
# editar .env: DB_HOST=127.0.0.1, DB_PORT=5433 (o tu PostgreSQL), DB_DATABASE=sg_lkw
php artisan key:generate
php artisan migrate --seed
php artisan serve            # http://localhost:8000
```

## Comandos de base de datos

```bash
php artisan migrate --seed          # migrar + datos iniciales (idempotente)
php artisan migrate:fresh --seed    # recrear desde cero (borra todo; solo dev)
php artisan db:seed                 # re-sembrar (no duplica)
```

Datos iniciales: 3 sucursales (**La Paz, Cochabamba, Santa Cruz**), 13 roles
provisionales, el catálogo de permisos y **una** cuenta de administración.

## Usuarios iniciales de prueba

La Fase 0 siembra **solo la cuenta de administración**; el resto de usuarios se
crean desde la administración (el registro público está deshabilitado).

- **Administrador:** `admin@lkw.local` (o el `SEED_ADMIN_EMAIL` que definas).
  - En **desarrollo**, si no fijas `SEED_ADMIN_PASSWORD`, el seeder genera una
    contraseña aleatoria y la muestra **una sola vez en la consola** del comando
    `migrate --seed`. Se exige cambiarla al entrar.
  - En **staging/producción** `SEED_ADMIN_EMAIL` y `SEED_ADMIN_PASSWORD` son
    obligatorias; si faltan, el seeder se detiene. No hay contraseñas por defecto.

Para probar roles y aislamiento entre sucursales, entra como administrador y crea
usuarios con los roles provisionales (`docs/USUARIOS_ROLES_PERMISOS.md`),
asignándoles distintas sucursales.

## Flujo de acceso

```
Login  →  Seleccionar sucursal  →  "Mi trabajo de hoy"  →  módulos filtrados
```

La sucursal activa se guarda en la sesión del servidor y filtra todo lo visible.
Los permisos se verifican **en el servidor**; ocultar botones es solo cosmético.
Los errores 403 llevan a un destino válido según el estado (sin bucles).

## Pruebas y calidad

La suite usa **SQLite en memoria** y una sesión/caché de tipo `array`. El
contenedor corre con `APP_ENV=local`, así que **no** asumas que
`php artisan test` toma el entorno de pruebas por sí solo: ejecútala **aislada**,
forzando el entorno de test (así queda garantizado que no toca la base de
desarrollo):

```bash
# Dentro de Docker — suite AISLADA (recomendado)
docker compose exec \
  -e APP_ENV=testing -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: \
  -e SESSION_DRIVER=array -e CACHE_STORE=array \
  app vendor/bin/phpunit

# Estilo de código y auditoría de dependencias
docker compose exec app vendor/bin/pint --test
docker compose exec app composer audit

# Suite contra PostgreSQL real (base EXCLUSIVA lkw_test; nunca sg_lkw)
docker compose exec db createdb -U lkw lkw_test           # una vez (ignora si ya existe)
docker compose exec -e APP_ENV=testing app vendor/bin/phpunit -c phpunit.pgsql.xml
```

`phpunit.xml` ya fija esas variables con `force="true"`; pasarlas de forma
explícita evita cualquier duda cuando el contenedor arranca en `APP_ENV=local`.
`phpunit.pgsql.xml` hereda la conexión del contenedor y **fuerza**
`DB_DATABASE=lkw_test`, así que la suite de PostgreSQL nunca toca `sg_lkw`.

La suite cubre **68 pruebas / 243 aserciones** confirmadas en **SQLite** (0
fallos) y **Pint** 75 archivos sin observaciones. En esta iteración se añadieron
pruebas de escalabilidad de importación (`ImportacionArchivoTest`,
`ImportacionMemoriaTest`) **pendientes de ejecutar** con el comando de arriba. La
corrida contra **PostgreSQL `lkw_test`** usa el comando de PostgreSQL. Ver
`docs/PRUEBAS_FASE_0.md`.

## Escalabilidad y producción

La base está preparada para crecer sin reconstruirse: aplicación **sin estado
local** (sesiones/caché/colas por configuración `database`→`redis`), archivos por
`Storage` (local privado → S3), **importación por archivo** con payload pequeño y
lectura por bloques, listados paginados con índices, y readiness `/health/ready`
(app + base de datos). Para producción escalable hay una configuración separada
`docker-compose.prod.yml` (imagen inmutable, réplicas de app/worker, migraciones
como paso controlado). Ruta de crecimiento, indicadores y qué no hacer:
`docs/ESCALABILIDAD.md`.

## Documentación (`docs/`)

Diagnóstico del traslado, alcance, arquitectura, herramientas, base de datos,
diccionario de datos, usuarios/roles/permisos, sucursales, seguridad,
importación de datos, respaldo y restauración, despliegue, pruebas, decisiones
pendientes de LKW, entrega y configuración de Git.

## Repositorio Git

Repositorio propio, independiente. Historia en `sg-lkw-fase0.bundle`; cómo
dejarlo funcionando en `docs/GIT.md`.

## Reproducibilidad

`vendor/` no se versiona: se reproduce con `composer install` desde
`composer.lock` (versiones exactas). No se requieren pasos manuales fuera de este
README.
