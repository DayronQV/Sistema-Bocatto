#!/bin/sh
# Sonda de salud de la API: pide /up directamente a PHP-FPM (sin pasar por nginx).
# Responde bien solo cuando PHP-FPM atiende y Laravel arranca completo.
SCRIPT_NAME=/index.php \
SCRIPT_FILENAME=/var/www/backend/public/index.php \
REQUEST_URI=/up \
REQUEST_METHOD=GET \
HTTP_HOST=localhost \
SERVER_NAME=localhost \
SERVER_PORT=80 \
cgi-fcgi -bind -connect 127.0.0.1:9000 2>/dev/null | grep -q 'Application up'
