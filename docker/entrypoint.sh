#!/usr/bin/env bash
set -e

# Orden correcto de arranque respecto a APP_KEY y al cache de configuracion:
#
#  - En PRODUCCION se cachea config/rutas/vistas (mejora el rendimiento). Se
#    asume que APP_KEY y el resto de variables ya estan definidas.
#  - En DESARROLLO NO se cachea la configuracion: el codigo va montado y las
#    variables (incluida APP_KEY generada despues con key:generate) cambian; un
#    config:cache dejaria una clave/URL obsoleta. Se limpia cualquier cache
#    previa para que la app lea siempre el .env actual.
#
# Migraciones y seeders NO se ejecutan aqui: son un paso explicito de
# instalacion/despliegue (ver README y docs/DESPLIEGUE.md).

# El código se monta desde Windows en desarrollo y ese montaje reemplaza los
# propietarios definidos durante el build. Normalizar antes y después de los
# comandos Artisan evita que PHP-FPM pierda acceso a vistas compiladas y logs.
mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/private/importaciones storage/app/private/evidencias
chown -R www-data:www-data storage bootstrap/cache || true
chmod -R ug+rwX storage bootstrap/cache || true

if [ "${APP_ENV}" = "production" ]; then
    php artisan config:cache
    # Las rutas de salud usan closures deliberadamente simples y sin estado;
    # Laravel no puede serializarlas en route:cache.
    php artisan route:clear
    php artisan view:cache
else
    php artisan optimize:clear || true
fi

# En despliegues de prueba puede solicitarse una preparación automática de la
# base de datos. Se mantiene desactivada por defecto para no ejecutar seeders
# accidentalmente en instalaciones existentes.
if [ "${RUN_MIGRATIONS}" = "true" ]; then
    php artisan migrate --force --seed
fi

chown -R www-data:www-data storage bootstrap/cache || true
chmod -R ug+rwX storage bootstrap/cache || true

exec "$@"
