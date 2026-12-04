# Sistema-Bocatto

Proyecto académico de pedidos de comida rápida para negocios independientes.
BOCATTO será uno de los dos negocios iniciales; el nombre del segundo está pendiente.

El repositorio contiene dos partes:
- `backend/`: Laravel 13 y PHP 8.4, API REST y PostgreSQL 16.
- `frontend/`: React 19 con JSX, Tailwind CSS 4 y Vite 8.
- `Docs/`: requerimientos, definiciones del sistema, arquitectura y plan.
- `docker/` y `docker-compose.yml`: entorno de desarrollo.

React consulta la API mediante HTTP y JSON usando Fetch.
Actualmente solo existe una página inicial y
un endpoint público de estado; la autenticación y el aislamiento multitenant
siguen pendientes.

## Ejecutar el proyecto ya preparado

Desde la raíz del repositorio, con Docker en funcionamiento:

```powershell
docker compose up -d --build
```

- [Frontend React](http://localhost:5173): abrir aquí la aplicación.
- [Estado de la API](http://localhost:8000/api/status): respuesta JSON de Laravel.
- [Backend](http://localhost:8000): identificación de la API, sin pantallas React.

El servicio `app` ejecuta PHP y Composer desde `backend/`; `vite` ejecuta
Node.js y NPM desde `frontend/`; `db` mantiene PostgreSQL. Los comandos Docker
se ejecutan desde la raíz, no dentro de esas carpetas.

## Instalación nueva

1. Copiar `backend/.env.example` a `backend/.env`. La configuración de ejemplo
   coincide con PostgreSQL de desarrollo de Compose. No versionar `.env`.
2. Preparar las dependencias y arrancar:

   ```powershell
   docker compose build app
   docker compose run --rm --no-deps app composer install
   docker compose run --rm --no-deps vite npm ci
   docker compose up -d
   docker compose exec -T app php artisan key:generate
   docker compose exec -T app php artisan migrate --path=database/migrations/0001_01_01_000000_create_users_table.php --path=database/migrations/0001_01_01_000001_create_cache_table.php --path=database/migrations/0001_01_01_000002_create_jobs_table.php
   ```

La clave se genera una sola vez para una instalación nueva. Las migraciones
actuales son las tablas base de Laravel. En una instalación existente se
conservan `backend/.env`, la clave de aplicación y el volumen PostgreSQL.

En F01 se aplican únicamente las tres migraciones base indicadas. Las
migraciones de negocio se completan y ejecutan en las fases correspondientes;
la estructura de tenants pertenece a F02.

## Comunicación frontend–backend

`frontend/src/services/api.js` utiliza por defecto `/api`.
En desarrollo el proxy de Vite reenvía estas solicitudes a `http://app:8000`
dentro de Docker, conservando el host solicitado. El navegador consulta
`http://localhost:5173/api/status`, que responde desde Laravel.

`frontend/.env.example` muestra las opciones para trabajar fuera de Docker:
`API_PROXY_TARGET=http://localhost:8000` y `VITE_API_BASE_URL=/api`.
Compose ya define el destino interno del proxy; no hace falta crear ese archivo
para el entorno Docker. Las variables `VITE_*` son públicas: no contienen secretos.

La API pública actual no requiere cookies ni tokens. El mecanismo de
autenticación, CSRF y configuración de dominios se definirá en F03.

## Archivos principales

- `backend/routes/api.php`: endpoint `GET /api/status`.
- `backend/bootstrap/app.php`: registro de rutas API y errores JSON.
- `frontend/index.html`: documento de entrada de React.
- `frontend/src/app.jsx`: arranque de React.
- `frontend/src/pages/Home.jsx`: página inicial y consulta de estado.
- `frontend/src/services/api.js`: acceso HTTP a la API.
- `frontend/src/styles/app.css`: Tailwind.
- `frontend/vite.config.js`: servidor React, compilación y proxy de desarrollo.

El modelo `User`, las migraciones, factories y seeders base de Laravel se
conservan para las siguientes fases. Laravel Boost es una herramienta de
desarrollo para instrucciones de agentes, no un sistema de autenticación.

## Verificación y compilación

```powershell
docker compose exec -T app php artisan test --compact
docker compose run --rm --no-deps vite npm run build
```

La compilación genera `frontend/dist/`. No se versionan las dependencias,
archivos `.env` ni recursos compilados. Los archivos de bloqueo de Composer
y NPM sí se conservan.

Para revisar el build localmente con el mismo proxy de API:

```powershell
docker compose stop vite
docker compose run --rm --service-ports --no-deps vite npm run preview
```

Detener la vista previa con Ctrl+C y volver a iniciar el desarrollo con
`docker compose up -d vite`. Vite preview es solo una comprobación local.
En producción se debe servir `frontend/dist/` con un servidor web y reenviar
`/api` a Laravel, o definir un dominio de API y CORS según el despliegue.

La siguiente fase prevista es F02: base multitenant. Login, registro y
recuperación corresponden a F03; no están implementados.

## Configuración local

| Acceso | Dirección |
| --- | --- |
| Frontend central | http://localhost:5173 |
| Frontend de demostración BOCATTO | http://bocatto.localhost:5173 |
| Frontend de otro negocio de demostración | http://otro-local.localhost:5173 |
| API local | http://localhost:8000/api/status |

El dominio base es `localhost`. Los subdominios anteriores preparan las
direcciones de desarrollo; la resolución y el aislamiento de negocios se
implementan en F02. Mientras tanto muestran la misma página inicial.
`otro-local` es un identificador de demostración, no el nombre comercial
definitivo del segundo negocio.

`backend/config/tenancy.php` define el dominio base, los dominios centrales
y los slugs reservados. Vite admite subdominios `.localhost` y conserva el
host al reenviar `/api` a Laravel. Si el equipo no resuelve esos nombres,
pueden añadirse estas entradas a `C:\Windows\System32\drivers\etc\hosts`
con un editor abierto como administrador:

```text
127.0.0.1 bocatto.localhost
127.0.0.1 otro-local.localhost
```

El idioma principal de Laravel es `es`, con respaldo `en`. Esto selecciona
traducciones disponibles; los mensajes de validación en español se incorporan
con los formularios. Faker utiliza `es_ES` para datos ficticios de pruebas;
esa preferencia no cambia la lógica comercial ni la cobertura de entrega.

`backend/config/business.php` define moneda USD y zona horaria comercial
`America/Guayaquil`. Laravel conserva UTC en su configuración general para
almacenar instantes; la presentación y las reglas de calendario comercial
utilizan la zona configurada. No se realiza una conversión automática de
todas las respuestas por la sola existencia de este archivo.

Las cookies de sesión, cuando se utilicen, tienen alcance del host
(`SESSION_DOMAIN=null`), `HttpOnly` y `SameSite=lax`. La autenticación
de la API y su configuración final por dominio corresponden a F03.

Después de editar `.env`, ejecutar:

```powershell
docker compose exec -T app php artisan config:clear
docker compose exec -T app php artisan config:show business
docker compose exec -T app php artisan config:show tenancy
```

Las pruebas básicas usan SQLite en memoria, según `backend/phpunit.xml`.
Las pruebas de integridad y aislamiento con PostgreSQL se incorporan con
las entidades multitenant. El seguimiento de las fases está en
`Docs/CHECKLIST.md`.
