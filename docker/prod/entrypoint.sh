#!/bin/sh
# Prepara Laravel con las variables reales del contenedor y arranca el proceso pedido
# (php-fpm, el trabajador de la cola o el planificador).
set -e
cd /var/www/backend

# Clave de cifrado. Si el .env no trae APP_KEY, el servicio que prepara la plataforma (BOCATTO_SETUP=true)
# la genera una sola vez en el volumen compartido de storage; el worker y el planificador la leen de ahí.
KEY_FILE=storage/app/private/.app_key
if [ -z "${APP_KEY:-}" ]; then
    if [ "${BOCATTO_SETUP:-false}" = "true" ] && [ ! -s "$KEY_FILE" ]; then
        (umask 077 && php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$KEY_FILE")
        echo "entrypoint: se generó APP_KEY en el volumen de storage."
    fi
    i=0
    while [ ! -s "$KEY_FILE" ] && [ "$i" -lt 60 ]; do i=$((i + 1)); sleep 1; done
    if [ ! -s "$KEY_FILE" ]; then
        echo "entrypoint: falta APP_KEY y no se encontró en $KEY_FILE." >&2
        exit 1
    fi
    APP_KEY="$(cat "$KEY_FILE")"
    export APP_KEY
fi

php artisan config:cache --no-interaction
php artisan route:cache --no-interaction
php artisan event:cache --no-interaction

# Solo el servicio "app" aplica las migraciones y, en una base vacía, carga los datos iniciales.
if [ "${BOCATTO_SETUP:-false}" = "true" ]; then
    php artisan bocatto:setup --no-interaction
fi

exec "$@"
