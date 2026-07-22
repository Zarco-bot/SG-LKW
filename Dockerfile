# ============================================================
# Imagen de PRODUCCION - Sistema de Gestion LKW (Fase 0)
# PHP-FPM 8.3 + Nginx en un contenedor, con PostgreSQL (pdo_pgsql).
#   docker build -t sg-lkw .
#   docker run -p 8080:8080 --env-file .env sg-lkw
# ============================================================
FROM php:8.3-fpm-alpine

# Dependencias del sistema y extensiones que usa Laravel + PostgreSQL
RUN apk add --no-cache nginx supervisor postgresql-dev icu-dev libzip-dev oniguruma-dev bash \
    && docker-php-ext-install pdo pdo_pgsql mbstring bcmath zip opcache intl

# Composer (desde la imagen oficial)
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Instalar dependencias PHP en capa cacheable
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts

# Codigo de la aplicacion
COPY . .
# Eliminar cualquier cache de arranque generada en desarrollo ANTES de regenerar
# el autoload y el descubrimiento de paquetes. Sin esto, un
# bootstrap/cache/packages.php viejo (que referencia dependencias de require-dev
# como nunomaduro/collision) rompe el build al instalar con --no-dev
# (Class "...CollisionServiceProvider" not found). El .dockerignore ya evita
# copiarlo; este 'rm' es una red de seguridad idempotente.
RUN rm -f bootstrap/cache/*.php \
    && mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && composer dump-autoload --optimize \
    && chown -R www-data:www-data storage bootstrap/cache \
    && cp docker/opcache.ini "$PHP_INI_DIR/conf.d/opcache.ini"

# Nginx + Supervisor
COPY docker/nginx.conf /etc/nginx/http.d/default.conf
COPY docker/supervisord.conf /etc/supervisord.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

EXPOSE 8080
ENTRYPOINT ["entrypoint"]
CMD ["supervisord", "-c", "/etc/supervisord.conf"]
