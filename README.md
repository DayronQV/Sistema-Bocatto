# Sistema-Bocatto

Proyecto académico de pedidos de comida rápida para negocios independientes.
BOCATTO será uno de los dos negocios iniciales; el nombre del segundo está pendiente.

El repositorio contiene dos partes:
- `backend/`: Laravel 13 y PHP 8.4, API REST y PostgreSQL 16.
- `frontend/`: React 19 con JSX, Tailwind CSS 4 y Vite 8.
- `Docs/`: requerimientos, definiciones del sistema, arquitectura y plan.
- `docker/` y `docker-compose.yml`: entorno de desarrollo.

React consulta la API mediante HTTP y JSON usando Fetch.
La página inicial consulta el estado de la API. El endpoint público del negocio
identifica su subdominio mediante middleware. Los negocios y sus administradores
iniciales se definen en seeders y se cargan sin preguntas. Las consultas de usuarios
se restringen al negocio actual. La autenticación y los permisos se implementan en F03.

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
   docker compose exec -T app php artisan migrate
   ```

La clave se genera una sola vez para una instalación nueva. Las migraciones
preparan las tablas base de Laravel, los negocios y la pertenencia de sus usuarios.
En una instalación existente se
conservan `backend/.env`, la clave de aplicación y el volumen PostgreSQL.

Cada usuario requiere un negocio válido y su correo es único dentro de ese negocio.
La migración de pertenencia requiere una tabla de usuarios vacía; las bases con
cuentas preexistentes necesitan preparar su asignación a negocios antes de ejecutarla.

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

- `backend/routes/api.php`: estado público y registro del grupo de rutas de negocio.
- `backend/routes/tenant.php`: `GET /api/tenant`, solo con un negocio válido.
- `backend/bootstrap/app.php`: registro de rutas API, middleware y errores JSON.
- `backend/app/Http/Middleware/ResolveTenant.php`: identifica y valida el negocio por subdominio.
- `backend/app/Tenancy/TenantContext.php`: conserva y restaura el negocio actual.
- `backend/app/Tenancy/TenantBuilder.php`: filtra consultas y comprueba escrituras por negocio.
- `backend/app/Models/Concerns/BelongsToTenant.php`: protege la pertenencia de los modelos comerciales.
- `backend/database/seeders/TenantSeeder.php`: datos iniciales de negocios y administradores.
- `backend/database/seeders/DatabaseSeeder.php`: ejecuta la carga de los seeders.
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

docker compose exec -T -e DB_CONNECTION=pgsql -e DB_DATABASE=bocatto app php artisan test --compact
docker compose run --rm --no-deps vite npm run build
```

La compilación genera `frontend/dist/`. No se versionan las dependencias,
archivos `.env` ni recursos compilados. Los archivos de bloqueo de Composer
y NPM sí se conservan.

El primer comando de pruebas usa SQLite y omite las pruebas específicas de PostgreSQL.
El segundo las incluye en esquemas temporales dentro de PostgreSQL; cada prueba
revierte sus cambios y conserva los datos de desarrollo.

Para revisar el build localmente con el mismo proxy de API:

```powershell
docker compose stop vite
docker compose run --rm --service-ports --no-deps vite npm run preview
```

Detener la vista previa con Ctrl+C y volver a iniciar el desarrollo con
`docker compose up -d vite`. Vite preview es solo una comprobación local.
En producción se debe servir `frontend/dist/` con un servidor web y reenviar
`/api` a Laravel, o definir un dominio de API y CORS según el despliegue.

F02 prepara la base multitenant y la carga inicial de negocios. El inicio de sesión,
el registro de clientes y la recuperación corresponden a F03; no están implementados.

`GET /api/tenant` devuelve únicamente el nombre y el slug del negocio del host.
Por ejemplo, `http://bocatto.localhost:5173/api/tenant` requiere un negocio registrado
con slug `bocatto`. Un subdominio desconocido, reservado o el dominio central
recibe un error 404 en esta ruta. El contexto del negocio se limpia al terminar
la solicitud, incluso ante una excepción. `/api/status` sigue disponible sin un negocio.

Los modelos comerciales usan `BelongsToTenant`; actualmente se aplica a `User`.
Sus consultas Eloquent incluyen `tenant_id` automáticamente, también para conteos,
búsquedas por ID y resolución de parámetros de rutas. Sin contexto se rechaza la
operación. Las altas reciben el negocio del contexto y las actualizaciones no
pueden trasladar registros a otro negocio. Los modelos de catálogo y pedidos
incorporarán el mismo control cuando se implementen en sus fases.

Los seeders y procesos internos usan `TenantContext::run($tenant, $callback)` para
trabajar explícitamente con un negocio y restaurar el contexto anterior al terminar.
`UserFactory` usa ese negocio y requiere que el contexto esté establecido.
`Tenant` es el registro central sin filtro, consultado antes de identificar el subdominio.

El filtro no se puede desactivar mediante `withoutGlobalScopes()`; las escrituras
masivas sin comprobaciones, como `upsert`, no están habilitadas para estos modelos.
El SQL directo (`DB::table`, `getQuery()` o conexiones de base de datos) queda fuera
de las garantías de Eloquent y no debe usarse para operaciones comerciales.
La autenticación, los roles y la propiedad de recursos se comprobarán en F03;
las pruebas de aislamiento no exponen rutas privadas de usuarios en la API real.

## Datos iniciales de negocios y administradores

El proveedor define los datos de cada negocio y su administrador en
`backend/database/seeders/TenantSeeder.php`. Allí se escriben el nombre, slug y los
datos de la cuenta inicial. `DatabaseSeeder` llama a ese seeder al ejecutar:

```powershell
docker compose exec -T app php artisan db:seed --no-interaction
```

La carga utiliza los datos del archivo y no hace preguntas en la terminal.
Crea los negocios y sus administradores en una transacción: si falla un guardado,
se revierte la carga. Cada administrador queda asociado a su negocio mediante
`tenant_id`, con rol `admin` y estado activo; la contraseña se almacena como hash.
Repetir la carga no duplica registros ni restablece contraseñas o estados de cuentas
existentes. Un correo inicial ocupado por una cuenta que no sea administradora
provoca un error, sin elevar sus permisos.

Los datos incluidos para la práctica son:

| Negocio de demostración | Slug | Correo del administrador |
| --- | --- | --- |
| BOCATTO | `bocatto` | `admin@bocatto.example` |
| Local de demostración | `otro-local` | `admin@otro-local.example` |

La contraseña ficticia de ambas cuentas es `Demo12345!`. El segundo nombre es
provisional; su nombre comercial definitivo está por definir. Estos datos de
demostración solo se cargan en los entornos `local` y `testing`.

Para preparar otros negocios se amplía la lista de datos del seeder, conservando
la misma lógica y las tablas compartidas. El proveedor entrega a cada dueño su
dirección de acceso y credenciales por un canal externo. No hay registro público
de negocios, panel de superadministrador ni módulo de contratos o suscripciones.
Los clientes se registrarán dentro de cada negocio en F03; el administrador
gestionará las cuentas de trabajadores. El inicio de sesión pertenece a F03.

## Configuración local

| Acceso | Dirección |
| --- | --- |
| Frontend central | http://localhost:5173 |
| Frontend de demostración BOCATTO | http://bocatto.localhost:5173 |
| Frontend de otro negocio de demostración | http://otro-local.localhost:5173 |
| API local | http://localhost:8000/api/status |

El dominio base es `localhost`. La API resuelve los subdominios de los negocios
registrados. La base de aislamiento corresponde a F02 y los permisos a F03;
el frontend todavía muestra la misma página inicial en esos dominios.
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
