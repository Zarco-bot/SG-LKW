# Herramientas y organización del proyecto

## Decisión: mantener Laravel

Se revisó si la tecnología era adecuada. No existe una razón técnica fuerte para
cambiarla, así que **se mantiene Laravel 11 con su estructura MVC**. Es un
framework maduro, con autenticación, autorización, migraciones, colas, pruebas y
un ecosistema estable, apropiado para un monolito modular que crecerá por fases.

## Pila tecnológica

| Capa | Tecnología | Motivo |
|---|---|---|
| Lenguaje | PHP 8.3 | Soporte moderno, tipado, rendimiento. |
| Framework | Laravel 11 (MVC) | Autenticación, autorización, ORM, colas y pruebas incluidas. |
| Base de datos | PostgreSQL 16 | Integridad, índices, concurrencia y volúmenes grandes. |
| Pruebas | SQLite en memoria | Suite rápida y aislada, sin tocar la base de desarrollo. |
| Vistas | Blade + CSS propio (`public/css/lkw.css`) | Sin dependencias de CDN; carga simple. |
| Contenedores | Docker Compose | Levantar el proyecto de forma reproducible. |
| Correo (dev) | Mailpit | Probar la recuperación de contraseña sin SMTP real. |
| Estilo de código | Laravel Pint | Formato consistente, verificado en CI. |
| Integración continua | GitHub Actions | Pint, auditoría de dependencias, migraciones y pruebas. |

## Organización del repositorio

Estructura estándar de Laravel: `app/` (modelos, controladores, middleware,
jobs, servicios), `routes/web.php` y `routes/api.php`, `database/`
(migraciones y seeders), `resources/views/` (Blade), `config/`, `tests/` y
`docs/`. El motor de importación vive en `app/Support/Importacion` y
`app/Jobs`.

## Entornos separados

- **Desarrollo:** Docker Compose (app + PostgreSQL + Mailpit); `APP_DEBUG=true`.
- **Pruebas:** SQLite en memoria vía `phpunit.xml` (variables con `force="true"`
  para que nunca usen la base de desarrollo). Validación adicional en PostgreSQL
  con `phpunit.pgsql.xml` (base dedicada `lkw_test`).
- **Producción:** imagen Docker autocontenida; `APP_DEBUG=false`, sesión y
  cookies seguras, PostgreSQL gestionado. Ver `DESPLIEGUE.md`.

## Reproducibilidad y sin dependencias manuales

- `composer.lock` versionado: `composer install` instala versiones exactas.
- Docker construye la imagen igual en cualquier máquina.
- `.env.example` documenta toda la configuración necesaria, sin secretos.
- No se requieren pasos manuales fuera de los descritos en el `README.md`.

## Nota de arquitectura (ADR resumido)

Se optó por un **monolito modular** en Laravel en lugar de microservicios: para
el tamaño y el ritmo por fases de LKW, un monolito bien organizado es más simple
de operar, desplegar y depurar, y admite separar módulos más adelante si hiciera
falta. PostgreSQL se eligió por integridad referencial e idoneidad para
volúmenes grandes e informes.
