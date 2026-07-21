#!/usr/bin/env bash
set -e
# Cachear configuracion/rutas/vistas en produccion (idempotente).
php artisan config:cache
php artisan route:cache
php artisan view:cache
# Nota: migraciones y seeders se ejecutan como paso de despliegue explicito,
# no en cada arranque del contenedor (ver docs/DESPLIEGUE.md).
exec "$@"
