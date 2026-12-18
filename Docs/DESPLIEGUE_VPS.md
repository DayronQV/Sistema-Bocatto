# Despliegue en un VPS

Esta guía publica Sistema-Bocatto en un servidor Linux con Docker. El entorno de desarrollo
(`compose.dev.yaml`) **no** debe usarse en producción: usa `php artisan serve`, Vite en modo
desarrollo, `APP_DEBUG=true` y comprueba cambios de código en cada solicitud.

## Qué se despliega

`docker-compose.prod.yml` levanta seis servicios:

| Servicio | Función |
| --- | --- |
| `web` | nginx: sirve el frontend compilado y reenvía `/api` a PHP-FPM conservando el `Host` (el negocio se resuelve por el subdominio). |
| `app` | PHP 8.4-FPM con OPcache sin comprobación de archivos, GD/WebP y phpredis. Guarda en caché la configuración, las rutas y los eventos al arrancar. |
| `queue` | Trabajador de la cola (comprobantes en PDF y correo de pago aprobado). |
| `scheduler` | Tareas programadas (limpieza de tokens vencidos). |
| `db` | PostgreSQL 16 con memoria ajustada. |
| `redis` | Caché y límites de solicitudes en memoria. |

Las fotografías del catálogo viven en el volumen `storage`, compartido por `app` y `queue`; la base de
datos, en `pgdata`. **Ambos volúmenes deben respaldarse.**

## Requisitos previos

1. Un VPS con 2 GB de RAM como mínimo (Docker y el plugin Compose instalados).
2. Un dominio con DNS **comodín**: `tudominio.com` y `*.tudominio.com` apuntando a la IP del VPS.
   Cada negocio vive en `{codigo}.tudominio.com` y la plataforma, en `tudominio.com`.
3. Puertos 80 y 443 abiertos. nginx termina HTTPS con certificados de **Let's Encrypt** (validación HTTP),
   uno para el dominio base, `www` y cada subdominio de negocio. Sin HTTPS los tokens viajarían en claro.
   El DNS se administra en el registrador (Namecheap BasicDNS): registros A `@`, `www` y `*` hacia la IP del VPS.
   En `.env.production`, `TRUSTED_PROXIES` queda vacío porque no hay proxy delante.

## Primera instalación

```bash
git clone <repositorio> sistema-bocatto && cd sistema-bocatto
cp deploy/env.production.example .env.production
```

Editar `.env.production`: dominio (`APP_URL`, `TENANCY_BASE_DOMAIN`, `PLATFORM_ADMIN_EMAIL`), claves
(`DB_PASSWORD`, `PLATFORM_ADMIN_PASSWORD`) y `APP_KEY`. Para que el cliente reciba el correo de pago
aprobado, configurar también `MAIL_MAILER=smtp` y los datos del servidor de correo (`MAIL_HOST`,
`MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`); con `MAIL_MAILER=log` el correo
solo se escribe en el registro y no sale del servidor:

```bash
docker compose -f docker-compose.prod.yml run --rm --entrypoint php app artisan key:generate --show
```

Certificados HTTPS (la primera vez nginx necesita alguno para arrancar el puerto 443: se puede copiar
uno provisional en `certs/fullchain.pem` y `certs/privkey.pem`). Con el DNS ya apuntando al VPS y `web`
en marcha:

```bash
sh deploy/renovar-certificados.sh
```

Programar la renovación diaria (solo renueva cuando faltan menos de 30 días):

```bash
(crontab -l 2>/dev/null; echo "17 3 * * * cd $HOME/bocatto && sh deploy/renovar-certificados.sh >> $HOME/renovar-certificados.log 2>&1") | crontab -
```

Al registrar un negocio nuevo, su subdominio debe añadirse al certificado:

```bash
DOMINIOS="$(cat ~/letsencrypt/dominios.txt) nuevo.tudominio.com" sh deploy/renovar-certificados.sh
```

Construir, arrancar y preparar la base de datos:

```bash
docker compose -f docker-compose.prod.yml --env-file .env.production up -d --build
docker compose -f docker-compose.prod.yml exec app php artisan migrate --force
docker compose -f docker-compose.prod.yml exec app php artisan db:seed --force
```

`db:seed` solo crea el superadministrador: en producción no se cargan negocios de demostración. Los
negocios se registran desde el panel de la plataforma.

Comprobar: `curl https://tudominio.com/api/status` debe responder `{"data":{"status":"ok",...}}`.

## Actualizar

La imagen de la API corre como `appuser` (uid/gid 1000). Antes de esa versión corría como `www-data` (uid 82),
así que, **una sola vez**, al actualizar desde una versión anterior hay que pasarle el volumen de archivos al nuevo
usuario (si no, la API no puede escribir fotos, logos ni facturas):

```bash
docker compose -f docker-compose.prod.yml --env-file .env.production run --rm --no-deps -u 0 --entrypoint chown app -R 1000:1000 /var/www/backend/storage/app
```

```bash
git pull
docker compose -f docker-compose.prod.yml --env-file .env.production up -d --build
docker compose -f docker-compose.prod.yml exec app php artisan migrate --force
```

Si hay fotografías subidas antes de la optimización de imágenes:

```bash
docker compose -f docker-compose.prod.yml exec app php artisan catalog:optimize-images
```

## Qué hace que vaya fluido

- **PHP-FPM + OPcache** (`docker/prod/php.ini`, `fpm.conf`): el código se compila una vez y se reutiliza;
  varios procesos atienden solicitudes en paralelo. Ajustar `pm.max_children` a la RAM (≈ 16 por cada 2 GB).
- **Caché de Laravel** (`docker/prod/entrypoint.sh`): `config:cache`, `route:cache` y `event:cache` al
  arrancar, con las variables reales del contenedor.
- **Redis** para la caché y los límites de solicitudes: sin una consulta a la base de datos por cada
  petición. La cola sigue en la base de datos para no perder trabajos.
- **nginx** (`docker/prod/nginx.conf`): compresión gzip, archivos con huella (`/assets/`) con caché de un
  año y `index.html` sin caché, de modo que un despliegue nuevo se ve de inmediato.
- **Imágenes**: se reducen a 1000 px y se guardan en WebP al subirlas; las direcciones con `?v=` se
  guardan una semana en el navegador.
- **Contraseñas**: `BCRYPT_ROUNDS=10` (≈ 60 ms por verificación).
- **Registros**: `LOG_LEVEL=warning`, a la salida de error del contenedor (`docker compose logs app`).

## Seguridad mínima antes de abrir al público

- `APP_DEBUG=false` y `APP_ENV=production` (ya vienen así en el ejemplo).
- No exponer PostgreSQL ni Redis: no tienen `ports` en el archivo de producción.
- Cortafuegos del VPS abierto solo a 22, 80 y 443; acceso SSH por llave.
- Respaldos periódicos: `docker compose -f docker-compose.prod.yml exec db pg_dump -U bocatto bocatto > respaldo.sql`
  y una copia del volumen `storage`.
