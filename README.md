# Sistema Bocatto

Plataforma web multitenant (SaaS) para la gestión de pedidos en línea de negocios de comida rápida.

## De qué trata el sistema

Bocatto permite que varios negocios de comida rápida vendan en línea desde una misma plataforma. Cada negocio tiene
su propia dirección web (`{negocio}.dominio`), su catálogo de productos, su equipo de trabajo y sus clientes, y la
información de un negocio nunca se mezcla con la de otro. El cliente arma su carrito, paga con una tarjeta ficticia
(simulador de pagos, sin cobros reales) y sigue su pedido hasta la entrega; el negocio lo prepara, lo envía con un
repartidor y consulta sus ventas. Es un proyecto académico con dos negocios de demostración: **Fast Food** y
**Burger City**.

| Rol | Qué hace |
| --- | --- |
| Superadministrador | Registra, suspende y reactiva negocios en la plataforma. |
| Administrador | Gestiona el catálogo, el equipo y consulta el panel de ventas de su negocio. |
| Despachador | Atiende los pedidos pagados y asigna un repartidor. |
| Repartidor | Ve sus pedidos asignados y confirma la entrega. |
| Cliente | Consulta el menú, compra, paga, sigue su pedido y descarga su comprobante en PDF. |

## Stack tecnológico

| Capa | Tecnología |
| --- | --- |
| Backend (API REST) | PHP 8.4, Laravel 13 |
| Autenticación | Laravel Sanctum (tokens Bearer, sin sesiones ni cookies) |
| Base de datos | PostgreSQL 16 |
| Frontend (SPA) | React 19, Vite 8, Leaflet (mapa de entrega); Tailwind CSS 4 solo por su reinicio de estilos |
| Comprobantes y correo | Dompdf (PDF) y Laravel Mail, ambos en segundo plano |
| Cola y caché | Redis (despliegue endurecido) o base de datos (desarrollo y VPS) |
| Contenedores | Docker y Docker Compose |
| Producción | AWS Lightsail, nginx con PHP-FPM y Cloudflare (HTTPS) |
| Pruebas y calidad | PHPUnit, `node:test`, Laravel Pint y GitHub Actions (CI) |

## Arquitectura del sistema

```mermaid
flowchart LR
    subgraph NAV["1 · Navegador (React 19 + Vite)"]
        TIENDA["Tienda del negocio<br/>fast-food.dominio<br/>(clientes)"]
        CENTRAL["Acceso central<br/>dominio principal<br/>(personal y superadmin)"]
    end

    EDGE["2 · Entrada<br/>Cloudflare (HTTPS)<br/>nginx en producción<br/>proxy de Vite en desarrollo"]

    subgraph API["3 · API REST (Laravel 13)"]
        MW["Middleware<br/>identifica el negocio<br/>valida token y rol"]
        CTRL["Controladores<br/>y Policies<br/>(rol y propietario)"]
        SRV["Servicios<br/>carrito · checkout<br/>pagos simulados"]
        MOD["Modelos Eloquent<br/>filtran siempre<br/>por negocio"]
        MW --> CTRL --> SRV --> MOD
    end

    subgraph BG["4 · Segundo plano"]
        Q["Cola de trabajos<br/>(Redis o tabla jobs)"]
        W["Worker<br/>comprobante PDF (Dompdf)<br/>y correo al cliente"]
        Q --> W
    end

    subgraph DATOS["5 · Datos"]
        PG[("PostgreSQL 16<br/>una sola base<br/>tenant_id en cada tabla")]
        FS[("Almacenamiento privado<br/>fotos · logos · PDF<br/>una carpeta por negocio")]
        RD[("Redis<br/>caché, límites de uso<br/>y cola")]
    end

    TIENDA -- "HTTPS · JSON<br/>token Bearer" --> EDGE
    CENTRAL -- "HTTPS · JSON<br/>token Bearer" --> EDGE
    EDGE -- "/api<br/>conserva el subdominio" --> MW
    MOD -- "consultas SQL" --> PG
    SRV -- "guarda y lee archivos" --> FS
    SRV -- "pago aprobado" --> Q
    W -- "guarda el PDF" --> FS
    W -- "lee el pedido" --> PG
    MW -. "límites de uso" .-> RD

    classDef cliente fill:#dbeafe,stroke:#1d4ed8,color:#0f172a
    classDef borde fill:#fef3c7,stroke:#b45309,color:#0f172a
    classDef capa fill:#dcfce7,stroke:#15803d,color:#0f172a
    classDef dato fill:#ede9fe,stroke:#6d28d9,color:#0f172a
    classDef fondo fill:#fee2e2,stroke:#b91c1c,color:#0f172a
    class TIENDA,CENTRAL cliente
    class EDGE borde
    class MW,CTRL,SRV,MOD capa
    class PG,FS,RD dato
    class Q,W fondo
```

- **Multitenancy con base compartida.** Todos los negocios usan las mismas tablas; cada fila lleva su `tenant_id`.
  Un filtro automático de Eloquent (`TenantBuilder`) agrega el negocio a todas las consultas, y las claves foráneas
  compuestas `(tenant_id, id)` impiden en la propia base de datos que un registro se relacione con otro negocio.
- **Identificación del negocio.** Las tiendas se resuelven por subdominio (`fast-food.dominio`); el personal entra
  por el dominio central, donde el negocio sale de su cuenta y de su token.
- **API sin estado.** No hay sesiones ni cookies: el navegador envía un token Bearer que vive 8 horas (30 días con
  «mantener sesión»), pertenece a un solo negocio y se revoca al cerrar sesión o al cambiar rol, correo, estado o
  contraseña.
- **Seguridad por capas.** Las policies de Laravel validan rol y propiedad en el servidor (ocultar botones en React
  no sustituye esos controles), y los endpoints sensibles tienen límite de solicitudes.
- **Pagos simulados.** Un pedido solo se paga una vez (transacción con bloqueo e idempotencia); los importes se
  calculan en centavos enteros.

El detalle completo está en [`Docs/ARCHITECTURE.md`](Docs/ARCHITECTURE.md) y el modelo de datos, en
[`Docs/DATABASE.md`](Docs/DATABASE.md).

## Estructura del proyecto

```text
Sistema-Bocatto/
├── backend/                  API en Laravel
│   ├── app/
│   │   ├── Http/             Controladores, middleware, requests y resources de la API
│   │   ├── Models/           Modelos Eloquent (con aislamiento por negocio)
│   │   ├── Policies/         Permisos por rol y por propietario
│   │   ├── Services/         Lógica de negocio: carrito, checkout, pagos, imágenes, comprobantes
│   │   ├── Tenancy/          Contexto y filtro de negocio (multitenancy)
│   │   ├── Jobs/             Trabajos en segundo plano (comprobante en PDF, correo de pago)
│   │   └── Console/          Comandos de Artisan propios
│   ├── database/
│   │   ├── migrations/       Estructura de la base de datos
│   │   ├── seeders/          Datos de demostración (y sus imágenes)
│   │   └── factories/        Fábricas para las pruebas
│   ├── routes/               api.php, central.php (acceso central), tenant.php (tiendas), staff.php (personal)
│   ├── config/               Configuración (tenancy, negocio, plataforma, Sanctum)
│   └── tests/                Pruebas automáticas (Feature y Unit)
├── frontend/                 Aplicación en React
│   ├── src/
│   │   ├── pages/            Pantallas (catálogo, carrito, pagos, pedidos, administración...)
│   │   ├── components/       Componentes reutilizables
│   │   ├── services/         Acceso a la API, sesión y carrito
│   │   └── styles/           Hojas de estilo por pantalla
│   ├── public/               Imágenes y recursos estáticos
│   └── tests/                Pruebas del cliente HTTP
├── docker/
│   ├── app/                  Imagen de desarrollo del backend
│   └── prod/                 Imagen multi-etapa sin root, nginx y PHP-FPM (despliegue endurecido y VPS)
├── deploy/                   Ejemplo de variables de entorno de producción
├── Docs/                     Documentación (arquitectura, base de datos, decisiones, despliegue)
├── .github/workflows/        Integración continua (CI)
├── compose.yaml              Despliegue endurecido local (un solo comando)
├── .env.example              Variables del despliegue endurecido (copiar a .env)
├── compose.dev.yaml          Entorno de desarrollo con recarga en caliente
└── docker-compose.prod.yml   Producción en el VPS (HTTPS con Cloudflare)
```

## Despliegue rápido y endurecido (un solo comando)

Es la forma de **ejecutar** el sistema en cualquier máquina con Docker, por ejemplo para revisarlo o auditarlo. Solo
necesita Docker (Docker Desktop o Docker Engine con Compose v2), Git y el puerto **8080** libre. No hay que instalar
PHP, Node ni PostgreSQL, ni ejecutar migraciones o seeders a mano.

```powershell
git clone https://github.com/DayronQV/Sistema-Bocatto.git
cd Sistema-Bocatto
```

```powershell
cp .env.example .env
```

```powershell
docker compose up -d --build
```

La primera construcción tarda unos minutos. Al arrancar, el servicio `app` genera la clave de cifrado si `.env` no
la trae, aplica las migraciones y, solo si la base está vacía, carga el superadministrador y los dos negocios de
demostración (`DEMO_DATA=true`). Repetir `up` no vuelve a sembrar ni borra datos.

```powershell
docker compose ps
```

Cuando `app`, `db`, `redis` y `web` digan `healthy`, abre:

| Pantalla | Dirección |
| --- | --- |
| Acceso central (personal y superadministrador) | http://localhost:8080 |
| Tienda de Fast Food | http://fast-food.localhost:8080 |
| Tienda de Burger City | http://burger-city.localhost:8080 |
| Estado de la API | http://localhost:8080/api/status |

Las cuentas de demostración están en [`Docs/DATOS_DEMOSTRACION.md`](Docs/DATOS_DEMOSTRACION.md) (superadministrador
`superadmin@bocatto.example`, contraseña `Bocatto#Admin2026`, definida en `.env`).

### Red y puertos

```mermaid
flowchart LR
    NAV["Navegador<br/>localhost:8080<br/>fast-food.localhost:8080"]

    subgraph APPNET["Red app_net (bridge)"]
        WEB["web · nginx 1.27 sin privilegios<br/>usuario nginx (uid 101)<br/>frontend compilado, escucha :8080"]
    end

    subgraph PHP["Procesos PHP · usuario appuser (uid 1000) · en app_net y data_net"]
        APP["app · API Laravel<br/>PHP-FPM, expose 9000"]
        QUEUE["queue · worker<br/>factura PDF y correo"]
        SCHED["scheduler<br/>tareas programadas"]
    end

    subgraph DATANET["Red data_net (bridge internal: sin salida a internet)"]
        DB[("db · PostgreSQL 16<br/>expose 5432<br/>volumen pgdata")]
        RD[("redis · Redis 7<br/>expose 6379, con contraseña<br/>volumen redisdata (AOF)")]
    end

    NAV -- "HTTP · puerto 8080 del host<br/>(único puerto publicado)" --> WEB
    WEB -- "FastCGI app:9000<br/>/api y /up" --> APP
    APP -- "SQL · db:5432" --> DB
    APP -- "caché, límites de uso<br/>y encola · redis:6379" --> RD
    QUEUE -- "toma los trabajos" --> RD
    QUEUE -- "lee el pedido" --> DB
    SCHED -- "limpieza diaria" --> DB

    classDef borde fill:#fef3c7,stroke:#b45309,color:#0f172a
    classDef capa fill:#dcfce7,stroke:#15803d,color:#0f172a
    classDef dato fill:#ede9fe,stroke:#6d28d9,color:#0f172a
    class NAV,WEB borde
    class APP,QUEUE,SCHED capa
    class DB,RD dato
```

| Servicio | Puerto en el host | Red | Healthcheck | Usuario |
| --- | --- | --- | --- | --- |
| `web` (nginx) | **8080 → 8080** (el único) | app_net | `wget /up` | nginx (uid 101) |
| `app` (PHP-FPM) | ninguno (`expose 9000`) | app_net + data_net | `/up` por FastCGI (`cgi-fcgi`) | appuser |
| `queue` (worker) | ninguno | app_net + data_net | reinicio automático | appuser |
| `scheduler` | ninguno | app_net + data_net | reinicio automático | appuser |
| `db` (PostgreSQL 16) | ninguno (`expose 5432`) | data_net | `pg_isready -U usuario -d base` | postgres |
| `redis` (Redis 7) | ninguno (`expose 6379`) | data_net | `redis-cli ping` | redis |

### Qué lo hace endurecido

- **Imagen multi-etapa** ([`docker/prod/Dockerfile`](docker/prod/Dockerfile)): Composer instala sin dependencias de
  desarrollo (`--no-dev`, autoload optimizado) y las extensiones `pdo_pgsql`, `redis`, `gd`, `intl`… se compilan en
  etapas aparte; la imagen final solo lleva el código, `vendor` y las bibliotecas que usan esas extensiones, sin
  compiladores ni Composer. Pesa 231 MB, frente a 809 MB de una imagen equivalente de una sola etapa.
- **Sin root**: la API, el worker y el planificador corren como `appuser` (uid/gid 1000). El código es de root y solo
  de lectura; `appuser` solo escribe en `storage/` y `bootstrap/cache/`. nginx usa la imagen sin privilegios
  (`nginxinc/nginx-unprivileged`, usuario `nginx`, uid 101) y escucha en 8080. Todos llevan `no-new-privileges` y
  `cap_drop: ALL`.
- **Secretos fuera de git**: todo sale de `.env` (inyectado con `env_file`); en el repositorio solo está
  `.env.example`, con valores de ejemplo. `.dockerignore` impide que `.env`, `.git`, pruebas o documentación entren
  en la imagen.
- **Datos aislados**: PostgreSQL y Redis no publican puertos y viven en una red `internal`; solo los alcanzan los
  procesos PHP, por nombre de servicio (`db`, `redis`). Redis exige contraseña.
- **Arranque ordenado y recuperación**: `depends_on` con `condition: service_healthy`, healthchecks en todos los
  servicios con estado y `restart: unless-stopped`. Si un proceso muere, Docker reinicia el contenedor.
- **Persistencia**: volúmenes nombrados `pgdata`, `redisdata` (AOF) y `storage` (fotos, logos y facturas PDF).
  `docker compose down` los conserva; solo `docker compose down -v` los borra.
- **Cola en Redis**: el pago aprobado encola la factura PDF y el correo, y el worker los procesa en segundo plano.

### Comprobaciones rápidas

```powershell
docker compose exec app whoami
```

```powershell
docker compose exec app php artisan migrate:status
```

```powershell
docker compose logs -f queue
```

```powershell
docker compose stats
```

Desde el host, `localhost:6379` rechaza la conexión, y `localhost:5432` también, salvo que el equipo tenga su propio
PostgreSQL instalado. `docker compose port db 5432` confirma que el contenedor no publica ese puerto.

### Detener y limpiar

```powershell
docker compose down
```

```powershell
docker compose down -v
```

El primero apaga y conserva los datos; el segundo también borra los volúmenes, para empezar de cero.

## Entorno de desarrollo (con recarga en caliente)

Para **programar**: monta el código con bind mounts, sirve la API con `php artisan serve` y el frontend con Vite, y
recarga los cambios al instante. Usa su propio archivo, `compose.dev.yaml`, que no se usa para desplegar. Para solo
**ejecutar** el sistema, usa el despliegue endurecido de la sección anterior. La primera vez tarda entre 5 y 10
minutos, casi todo descargando imágenes y dependencias.

### Qué necesitas instalado

- **Docker Desktop** (Windows, macOS) o Docker Engine con el plugin Compose (Linux). Ábrelo y espera a que diga
  que está en funcionamiento antes de seguir.
- **Git**.
- Un navegador moderno (Chrome, Edge o Firefox). No necesitas instalar PHP, Node ni PostgreSQL: todo corre
  dentro de Docker.
- Los puertos **5173** (aplicación), **8000** (API) libres en tu equipo.

### Desarrollo · paso 1. Descargar el proyecto

```powershell
git clone https://github.com/DayronQV/Sistema-Bocatto.git
cd Sistema-Bocatto
```

Todos los comandos siguientes se ejecutan desde esta carpeta, la raíz del repositorio (donde está
`compose.dev.yaml`). En Windows funcionan en PowerShell; en macOS o Linux, en cualquier terminal.

### Desarrollo · paso 2. Crear el archivo de configuración

Copia la configuración de ejemplo. No hace falta editarla: ya coincide con la base de datos de Docker.

```powershell
# Windows (PowerShell)
Copy-Item backend/.env.example backend/.env

# macOS o Linux
cp backend/.env.example backend/.env
```

### Desarrollo · paso 3. Construir las imágenes y descargar las dependencias

```powershell
docker compose -f compose.dev.yaml build app
docker compose -f compose.dev.yaml run --rm --no-deps app composer install
docker compose -f compose.dev.yaml run --rm --no-deps vite npm ci
```

Instalan las dependencias de PHP (Composer) y de JavaScript (npm) dentro de Docker. Es la parte más lenta.

### Desarrollo · paso 4. Generar la clave de la aplicación

```powershell
docker compose -f compose.dev.yaml run --rm --no-deps app php artisan key:generate
```

Se hace una sola vez y **antes de levantar el sistema**: si se genera después, hay que reiniciar el servicio
`app` (`docker compose -f compose.dev.yaml restart app`).

### Desarrollo · paso 5. Levantar el sistema

```powershell
docker compose -f compose.dev.yaml up -d
```

Arranca la base de datos, la API, la cola de trabajos, el frontend y Mailpit (correo de pruebas). Para comprobarlo:

```powershell
docker compose -f compose.dev.yaml ps
```

Deben aparecer `app`, `db`, `queue` y `vite` en estado «Up» (la base de datos, además, «healthy»).

### Desarrollo · paso 6. Crear las tablas y cargar los datos de demostración

Este comando ejecuta las **migraciones** (crea todas las tablas) y los **seeders** (cargan el superadministrador,
los dos negocios, su catálogo con imágenes, su personal, sus clientes, las tarjetas de pago y los pedidos de ejemplo):

```powershell
docker compose -f compose.dev.yaml exec -T app php artisan migrate:fresh --seed --force
```

Verás una lista de migraciones y de seeders terminando en `DONE`. Tarda unos 20 segundos. Cuidado: `migrate:fresh`
**borra todos los datos locales** y los vuelve a crear; es el comando correcto para empezar y también para volver
al estado inicial cuando quieras. Si solo quieres crear las tablas, sin datos de ejemplo, usa
`docker compose -f compose.dev.yaml exec -T app php artisan migrate`.

### Desarrollo · paso 7. Abrir el sistema

| Pantalla | Dirección |
| --- | --- |
| Acceso central (inicio de sesión de todo el personal y del superadministrador) | http://localhost:5173 |
| Tienda de Fast Food (clientes) | http://fast-food.localhost:5173 |
| Tienda de Burger City (clientes) | http://burger-city.localhost:5173 |
| Estado de la API | http://localhost:8000/api/status |
| Correos del sistema (Mailpit): aquí llega el «Pago aprobado» con la factura PDF adjunta | http://localhost:8025 |

Los navegadores modernos resuelven `*.localhost` solos. Si el tuyo no abre las tiendas, agrega estas líneas al
archivo `C:\Windows\System32\drivers\etc\hosts` (en Windows, con el editor abierto como administrador) o a
`/etc/hosts` (macOS y Linux):

```text
127.0.0.1 fast-food.localhost
127.0.0.1 burger-city.localhost
```

Para ingresar necesitas una cuenta: las de demostración están en [`Docs/DATOS_DEMOSTRACION.md`](Docs/DATOS_DEMOSTRACION.md)
(el superadministrador local es `superadmin@bocatto.example`, contraseña `Bocatto#Admin2026`).

### Uso diario

```powershell
docker compose -f compose.dev.yaml up -d       # encender el sistema
docker compose -f compose.dev.yaml stop        # apagarlo sin perder datos
docker compose -f compose.dev.yaml down -v     # apagarlo y borrar la base de datos y las dependencias (volver a empezar desde el paso 3)
docker compose -f compose.dev.yaml logs -f app # ver los mensajes de la API
```

Si cambias `backend/.env`, reinicia la API con `docker compose -f compose.dev.yaml restart app`.

### Problemas frecuentes

- **«Cannot connect to the Docker daemon» o similar:** Docker Desktop no está abierto. Ábrelo y espera a que inicie.
- **«port is already allocated»:** otro programa usa el puerto 5173 u 8000. Ciérralo o cambia el puerto en
  `compose.dev.yaml`.
- **La página abre pero dice «No pudimos abrir este negocio»:** falta cargar los datos (paso 6) o el navegador no
  resuelve `*.localhost` (ver el archivo `hosts` en el paso 7).
- **Error «No application encryption key»:** falta generar la clave (paso 4); después, `docker compose -f compose.dev.yaml restart app`.
- **La pantalla queda en blanco o `vite` no arranca:** faltan las dependencias de JavaScript; repite
  `docker compose -f compose.dev.yaml run --rm --no-deps vite npm ci` y luego `docker compose -f compose.dev.yaml up -d`.
- **Quieres volver todo al estado inicial:** repite el paso 6.

## Cómo funciona el inicio de sesión

- **Clientes.** Entran en la tienda de su negocio (`fast-food.dominio`, `burger-city.dominio`) con su correo y su
  contraseña. El negocio se identifica por la dirección; una cuenta de un negocio no existe en el otro. Pueden crear su
  cuenta con «Crear cuenta».
- **Personal y superadministrador.** Todos entran por una sola dirección, el **acceso central** (el dominio
  principal). El sistema busca la cuenta por su correo y verifica la contraseña; solo pide el «código del negocio»
  si el mismo correo existe en más de un negocio. Después entrega al navegador un token propio de ese negocio y
  lleva a la persona a su panel.
- **Qué ve cada rol.** El superadministrador, la gestión de **Negocios** (alta con logo y primer administrador); el
  administrador, el panel de ventas, el catálogo, los usuarios y los pedidos; el despachador, la lista de pedidos por
  atender; el repartidor, solo sus entregas; y el cliente, el catálogo, el carrito, sus pedidos y su cuenta.
- **Pago.** Se hace con tarjetas ficticias de un simulador, cada una con un saldo; si el saldo no alcanza, el pago se
  rechaza y el pedido puede reintentarse.

```mermaid
sequenceDiagram
    autonumber
    actor P as Personal / Superadmin
    participant C as Acceso central
    participant A as API Laravel
    participant D as PostgreSQL
    actor K as Cliente
    participant T as Tienda del negocio

    P->>C: correo y contraseña
    C->>A: POST /api/auth/login
    A->>D: busca la cuenta por correo (y negocio si hay varios)
    D-->>A: cuenta y negocio
    A-->>C: token Bearer ligado al negocio
    C-->>P: panel según su rol

    K->>T: correo y contraseña (subdominio del negocio)
    T->>A: POST /api/auth/login
    A->>D: busca la cuenta dentro de ese negocio
    A-->>T: token Bearer del negocio
    T-->>K: catálogo, carrito y pedidos
```

### Credenciales de demostración

Todas las cuentas, contraseñas y tarjetas de prueba de cada rol y de cada negocio están en
**[`Docs/DATOS_DEMOSTRACION.md`](Docs/DATOS_DEMOSTRACION.md)**. Es la guía para revisar el sistema sin crear nada.

## Pruebas

```powershell
docker compose -f compose.dev.yaml exec -T -e DB_CONNECTION=pgsql -e DB_DATABASE=bocatto app php artisan test --compact
docker compose -f compose.dev.yaml exec -T vite npm test
```

La primera comprueba la API en PostgreSQL con esquemas temporales (no toca los datos de demostración) y tarda unos 4
a 7 minutos; la segunda, el cliente HTTP del frontend. El estilo del código se corrige con
`docker compose exec -T app vendor/bin/pint`. El flujo de CI de GitHub Actions ejecuta las mismas comprobaciones.

## Documentación

| Documento | Contenido |
| --- | --- |
| [`Docs/DATOS_DEMOSTRACION.md`](Docs/DATOS_DEMOSTRACION.md) | Credenciales por rol y por negocio, y tarjetas de prueba |
| [`Docs/ARCHITECTURE.md`](Docs/ARCHITECTURE.md) | Arquitectura y decisiones técnicas |
| [`Docs/DATABASE.md`](Docs/DATABASE.md) | Modelo de datos |
| [`Docs/DECISIONS.md`](Docs/DECISIONS.md) | Alcance y decisiones del proyecto |
| [`Docs/DESPLIEGUE_VPS.md`](Docs/DESPLIEGUE_VPS.md) | Publicación en un servidor (producción) |
| [`Docs/LATENCIA.md`](Docs/LATENCIA.md) | Medición y corrección de la lentitud |
| [`Docs/Requerimientos/`](Docs/Requerimientos) | Requerimientos del sistema |
