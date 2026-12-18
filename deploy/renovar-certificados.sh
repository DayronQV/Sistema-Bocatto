#!/bin/sh
# Emite o renueva los certificados HTTPS de Let's Encrypt del VPS y los deja donde nginx los lee.
# Uso (desde la raíz del proyecto en el VPS):
#   sh deploy/renovar-certificados.sh                 # renueva solo si faltan menos de 30 días
#   DOMINIOS="... nuevo.incidenciasupse.site" sh deploy/renovar-certificados.sh   # al crear un negocio nuevo
# La última lista de dominios se guarda en $LE_DIR/dominios.txt y la usan las renovaciones siguientes,
# así un subdominio añadido no se pierde en la renovación diaria.
# Programado en el crontab del usuario para ejecutarse a diario (ver Docs/DESPLIEGUE_VPS.md).
set -eu

cd "$(dirname "$0")/.."
RAIZ="$(pwd)"
LE_DIR="${LE_DIR:-$HOME/letsencrypt}"
LISTA="$LE_DIR/dominios.txt"
COMPOSE="docker compose -f docker-compose.prod.yml --env-file .env.production"

mkdir -p "$LE_DIR" "$RAIZ/acme" "$RAIZ/certs"

if [ -z "${DOMINIOS:-}" ] && [ -s "$LISTA" ]; then
    DOMINIOS="$(cat "$LISTA")"
fi
DOMINIOS="${DOMINIOS:-incidenciasupse.site www.incidenciasupse.site fast-food.incidenciasupse.site burger-city.incidenciasupse.site}"
echo "$DOMINIOS" > "$LISTA"

ARGS=""
for d in $DOMINIOS; do ARGS="$ARGS -d $d"; done

# Validación HTTP-01: certbot deja el desafío en ./acme y nginx lo sirve en /.well-known/acme-challenge/.
# shellcheck disable=SC2086
docker run --rm \
    -v "$LE_DIR:/etc/letsencrypt" \
    -v "$RAIZ/acme:/var/www/acme" \
    certbot/certbot certonly --webroot -w /var/www/acme \
    --cert-name bocatto $ARGS \
    --non-interactive --agree-tos --register-unsafely-without-email \
    --keep-until-expiring --expand

# Los archivos de live/ son enlaces simbólicos: se copian con su contenido real.
NUEVO="$LE_DIR/live/bocatto"
if ! sudo cmp -s "$NUEVO/fullchain.pem" "$RAIZ/certs/fullchain.pem" 2>/dev/null; then
    sudo cat "$NUEVO/fullchain.pem" > "$RAIZ/certs/fullchain.pem"
    sudo cat "$NUEVO/privkey.pem" > "$RAIZ/certs/privkey.pem"
    chmod 600 "$RAIZ/certs/privkey.pem"
    $COMPOSE exec -T web nginx -s reload </dev/null
    echo "Certificado actualizado y nginx recargado."
else
    echo "El certificado sigue vigente: no hubo cambios."
fi
