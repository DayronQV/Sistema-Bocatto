# Imágenes endurecidas: `app` (PHP-FPM: API, cola y planificador) y `web` (nginx + frontend compilado).
# Se construyen desde la raíz del repositorio con compose.yaml (local) o docker-compose.prod.yml (VPS).
# Cada etapa de compilación deja sus herramientas atrás: la imagen final solo lleva lo que se ejecuta.

# Imagen base de nginx: compose.yaml (local) usa la variante sin privilegios (usuario nginx, uid 101, puerto 8080);
# el VPS conserva la oficial porque escucha en 80/443 y lee los certificados del host.
ARG NGINX_IMAGE=nginx:1.27-alpine

# ---------- Etapa 1 (builder): dependencias PHP sin paquetes de desarrollo ----------
FROM composer:2 AS vendor
WORKDIR /app
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY backend/ ./
RUN composer dump-autoload --no-dev --classmap-authoritative --optimize --no-interaction

# ---------- Etapa 2 (builder): extensiones de PHP compiladas ----------
FROM php:8.4-fpm-alpine AS php-ext
# Los paquetes de Alpine siguen la versión de la imagen base (fijarlos rompe la compilación cuando Alpine publica
# parches); $PHPIZE_DEPS va sin comillas a propósito, porque es una lista de paquetes.
# hadolint ignore=DL3018,SC2086
RUN apk add --no-cache $PHPIZE_DEPS libpq-dev icu-dev libzip-dev libwebp-dev libjpeg-turbo-dev libpng-dev \
    && docker-php-ext-configure gd --with-webp --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql intl zip gd opcache pcntl \
    && pecl install redis-6.3.0 \
    && docker-php-ext-enable redis

# ---------- Etapa 3 (builder): frontend compilado ----------
FROM node:22-alpine AS frontend
WORKDIR /app
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci
COPY frontend/ ./
# El frontend distingue la página central de los negocios con el dominio base, que se fija al compilar.
ARG VITE_TENANCY_BASE_DOMAIN=localhost
ENV VITE_TENANCY_BASE_DOMAIN=$VITE_TENANCY_BASE_DOMAIN
RUN npm run build

# ---------- Etapa final (runtime): API con PHP-FPM, sin compiladores y sin root ----------
FROM php:8.4-fpm-alpine AS app

# Solo las bibliotecas que usan las extensiones en ejecución; fcgi aporta cgi-fcgi para la sonda de salud.
# Usuario y grupo de sistema dedicados (uid/gid 1000), sin shell ni directorio personal.
# hadolint ignore=DL3018
RUN apk add --no-cache libpq icu-libs libzip libwebp libjpeg-turbo libpng fcgi \
    && addgroup -S -g 1000 appgroup \
    && adduser -S -D -H -u 1000 -G appgroup -s /sbin/nologin appuser \
    && sed -i -e '/^user = /d' -e '/^group = /d' /usr/local/etc/php-fpm.d/www.conf

COPY --from=php-ext /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=php-ext /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/
COPY docker/prod/php.ini /usr/local/etc/php/conf.d/zz-bocatto.ini
COPY docker/prod/fpm.conf /usr/local/etc/php-fpm.d/zz-bocatto.conf
COPY --chmod=755 docker/prod/entrypoint.sh /usr/local/bin/entrypoint
COPY --chmod=755 docker/prod/healthcheck.sh /usr/local/bin/healthcheck

WORKDIR /var/www/backend
# El código queda de root y solo lectura para appuser; únicamente storage/ y bootstrap/cache/ son escribibles.
COPY --from=vendor /app ./
RUN mkdir -p storage/app/private storage/app/public storage/framework/cache storage/framework/views \
        storage/framework/sessions storage/logs bootstrap/cache \
    && chown -R appuser:appgroup storage bootstrap/cache \
    && chmod -R u=rwX,g=rX,o= storage bootstrap/cache

USER appuser
EXPOSE 9000
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]

# ---------- Servidor web: nginx con el frontend ----------
FROM ${NGINX_IMAGE} AS web
# nginx.conf (VPS, con HTTPS de Let's Encrypt) o nginx.http.conf (despliegue local, solo HTTP).
ARG NGINX_CONF=nginx.conf
COPY docker/prod/${NGINX_CONF} /etc/nginx/conf.d/default.conf
COPY docker/prod/nginx-locations.conf /etc/nginx/snippets/bocatto-locations.conf
COPY --from=frontend /app/dist /var/www/frontend
