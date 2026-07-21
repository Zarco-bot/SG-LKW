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

if [ "${APP_ENV}" = "production" ]; then
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
else
    php artisan optimize:clear || true
fi

exec "$@"
