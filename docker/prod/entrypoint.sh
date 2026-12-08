#!/bin/sh
# Deja en caché la configuración, las rutas y los eventos (con las variables reales del contenedor) y
# arranca el proceso pedido: php-fpm o el trabajador de la cola.
set -e
cd /var/www/backend
php artisan config:cache --no-interaction
php artisan route:cache --no-interaction
php artisan event:cache --no-interaction
exec "$@"
