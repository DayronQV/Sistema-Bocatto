# Imágenes de producción: `app` (PHP-FPM + cola) y `web` (nginx + frontend compilado).
# Se construyen desde la raíz del repositorio con docker-compose.prod.yml.

# ---------- Dependencias PHP (sin paquetes de desarrollo) ----------
FROM composer:2 AS vendor
WORKDIR /app
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY backend/ ./
RUN composer dump-autoload --no-dev --classmap-authoritative --optimize --no-interaction

# ---------- Frontend compilado ----------
FROM node:22-alpine AS frontend
WORKDIR /app
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci
COPY frontend/ ./
# El frontend distingue la página central de los negocios con el dominio base, que se fija al compilar.
ARG VITE_TENANCY_BASE_DOMAIN=localhost
ENV VITE_TENANCY_BASE_DOMAIN=$VITE_TENANCY_BASE_DOMAIN
RUN npm run build

# ---------- API: PHP-FPM ----------
FROM php:8.4-fpm-alpine AS app

RUN apk add --no-cache libpq icu-libs libzip libwebp libjpeg-turbo libpng \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS libpq-dev icu-dev libzip-dev libwebp-dev libjpeg-turbo-dev libpng-dev \
    && docker-php-ext-configure gd --with-webp --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql intl zip gd opcache pcntl \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps \
    && rm -rf /tmp/pear

COPY docker/prod/php.ini /usr/local/etc/php/conf.d/zz-bocatto.ini
COPY docker/prod/fpm.conf /usr/local/etc/php-fpm.d/zz-bocatto.conf
COPY docker/prod/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

WORKDIR /var/www/backend
COPY --from=vendor /app ./
RUN mkdir -p storage/framework/cache storage/framework/views storage/framework/sessions storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]

# ---------- Servidor web: nginx con el frontend ----------
FROM nginx:1.27-alpine AS web
COPY docker/prod/nginx.conf /etc/nginx/conf.d/default.conf
COPY docker/prod/nginx-locations.conf /etc/nginx/snippets/bocatto-locations.conf
COPY --from=frontend /app/dist /var/www/frontend
