# Evidencias de entrega — 8 de noviembre de 2026

Proyecto: SG-LKW  
Entorno: Docker Desktop, Laravel/PHP 8.3.35 y PostgreSQL 16.

## 1. Servicios del sistema

Se ejecutó `docker compose up -d` y los servicios quedaron activos:

- `sg-lkw-app`: activo en `127.0.0.1:8080`.
- `sg-lkw-db`: activo y saludable en `127.0.0.1:5433`.
- `sg-lkw-worker`: activo.
- `sg-lkw-scheduler`: activo.
- `sg-lkw-mailpit`: activo y saludable.

## 2. Verificación de la aplicación

- `http://localhost:8080/login`: HTTP 200.
- `http://localhost:8080/health/ready`: HTTP 200, respuesta `{"estado":"ok","bd":"ok"}`.
- `http://localhost:8080/health/worker`: HTTP 200, respuesta `{"estado":"ok","worker":"ok"}`.

## 3. Base de datos

Se ejecutó `php artisan migrate:status`. Las 30 migraciones aparecen como `Ran`, incluyendo la estructura de sucursales, usuarios, permisos, clientes, vehículos, proformas, órdenes de servicio, auditoría, parámetros económicos, evidencias y registros UT.

## 4. Pruebas automáticas

Suite ejecutada dentro del contenedor con SQLite aislado:

```text
OK (230 tests, 1422 assertions)
Exit code: 0
```

## 5. Verificaciones de calidad

- Laravel Pint: `PASS`, 157 archivos.
- `composer validate --strict`: válido.
- `php artisan view:cache`: vistas compiladas correctamente.

## 6. Evidencia visual

Se capturaron las siguientes pantallas durante la verificación:

1. Pantalla de inicio de sesión del sistema SG-LKW.
2. Endpoint de salud de la aplicación y base de datos.
3. Endpoint de salud del worker.

## 7. Alcance demostrado

Estas verificaciones demuestran que la estructura inicial del sistema está levantada, los ambientes funcionan, la base de datos aplica sus migraciones y los servicios principales responden correctamente. La entrega no representa todavía la publicación en un servidor externo ni la aceptación final de LKW.
