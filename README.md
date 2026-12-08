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
se restringen al negocio actual. La autenticación, los roles y la administración
de despachadores están implementados mediante la API y formularios React.
El catálogo permite preparar un carrito y registrar pedidos pendientes de pago,
con datos de entrega e historial propio del cliente.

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

Las dependencias PHP están en el volumen `backend_vendor` y las de Node en
`node_modules`, dentro de Docker. El código continúa montado desde Windows;
Composer y NPM se ejecutan mediante sus servicios para mantener esos volúmenes.
En un entorno existente que necesite preparar el volumen PHP, ejecutar
`docker compose run --rm --no-deps app composer install` antes de levantar `app`.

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
preparan las tablas base de Laravel, los negocios, las cuentas, el catálogo,
los carritos y los pedidos con sus detalles.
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

La API pública no requiere autenticación. Las rutas privadas usan **tokens Bearer
de Laravel Sanctum** (API sin estado, sin sesiones ni cookies): `POST /api/auth/login`
devuelve `meta.token` y React lo envía en `Authorization: Bearer ...`. Cada token
guarda el `tenant_id` de su cuenta y el middleware lo lee para fijar el negocio antes
de autenticar; un token no sirve en otro negocio. Los tokens vencen (8 horas;
30 días con «mantener sesión»), se revocan al cerrar sesión y al cambiar rol,
correo, estado o contraseña. Al no haber cookies no hay CSRF. El token se guarda
en `localStorage`; las imágenes protegidas se descargan con el token y se muestran
con URL locales. CORS no permite otros orígenes; en producción usar HTTPS.

## Archivos principales

- `backend/routes/api.php`: estado público y registro del grupo de rutas de negocio.
- `backend/routes/tenant.php`: información del negocio, autenticación y gestión de despachadores.
- `backend/bootstrap/app.php`: registro de rutas API, middleware y errores JSON.
- `backend/app/Http/Middleware/ResolveTenant.php`: identifica y valida el negocio por subdominio.
- `backend/app/Tenancy/TenantContext.php`: conserva y restaura el negocio actual.
- `backend/app/Tenancy/TenantBuilder.php`: filtra consultas y comprueba escrituras por negocio.
- `backend/app/Models/Concerns/BelongsToTenant.php`: protege la pertenencia de los modelos comerciales.
- `backend/database/seeders/DatabaseSeeder.php`: vacío a propósito; no precarga negocios ni cuentas.
- `backend/database/seeders/assets/bocatto/`: imágenes de ejemplo de productos (hamburguesa, pizza, salchipapas y bebida).
- `backend/app/Http/Controllers/CatalogController.php`: consulta del menú con sesión activa.
- `backend/app/Services/CatalogImages.php`: almacenamiento y lectura de imágenes por negocio.
- `backend/app/Http/Controllers/AuthController.php`: sesión, registro y contraseña propia.
- `backend/app/Http/Controllers/StaffUserController.php`: administración de usuarios del personal.
- `backend/app/Policies/UserPolicy.php`: permisos sobre cuentas del negocio.
- `backend/app/Services/ShoppingCart.php`: propietario, selección y elección entre carritos.
- `backend/app/Services/CartSummary.php`: disponibilidad e importes calculados en centavos.
- `backend/app/Services/Checkout.php`: registro transaccional del pedido sin duplicados.
- `backend/app/Http/Controllers/OrderController.php`: pedidos propios del cliente.
- `frontend/index.html`: documento de entrada de React.
- `frontend/src/app.jsx`: arranque de React.
- `frontend/src/PlatformApp.jsx`: negocio, sesión y navegación según el rol.
- `frontend/src/pages/Home.jsx`: página inicial y consulta de estado.
- `frontend/src/services/api.js`: acceso HTTP a la API.
- `frontend/src/styles/app.css`: Tailwind y estilos generales.
- `frontend/src/styles/catalog.css`: catálogo y administración del menú.
- `frontend/src/services/useShoppingCart.js`: comunicación del carrito con la API.
- `frontend/src/pages/CartPage.jsx`, `CheckoutPage.jsx` y `OrdersPage.jsx`: compra e historial.
- `frontend/src/styles/shopping.css`: carrito, checkout e historial adaptables.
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

Las pruebas del cliente HTTP se ejecutan con `docker compose exec -T vite npm test`.
Utilizan el ejecutor de Node y verifican reutilización y renovación segura del
token CSRF, concurrencia y errores, sin dependencias de pruebas adicionales.

El entorno local usa cuatro procesos PHP y OPcache para evitar que una foto
bloquee las demás consultas. `docker/app/development.ini` comprueba cambios del
código en cada solicitud. Por `--no-reload`, los cambios de `backend/.env` requieren
`docker compose restart app`; editar PHP no requiere ese reinicio.
Las imágenes del catálogo se guardan en la caché privada del navegador, pero se
revalidan por la API: una foto sin cambios recibe HTTP 304 sin volver a transferir
sus bytes. La visibilidad y el tenant se comprueban antes de responder. Las fotos
administrativas conservan `no-store`.

Medición local de referencia: la tanda de ocho imágenes pasó de aproximadamente
3,0 s a 0,93 s; al revalidarlas tardó 0,50 s sin transferir sus 17,8 MB de contenido.
La consulta del catálogo se midió alrededor de 0,10 s, sin carga concurrente de
pruebas. Son mediciones de este entorno de desarrollo, no una garantía de producción.
La primera visita todavía descarga las fotografías originales.

La explicación del problema, sus causas y las correcciones está en
[Lentitud de la aplicación](Docs/LATENCIA.md).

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

## Acceso y cuentas

El acceso de cada negocio está en su subdominio: `http://{slug}.localhost:5173/login`.
El registro público en `/registro` crea únicamente clientes del negocio actual.
Las cuentas autenticadas acceden a `/cuenta` y pueden cambiar su contraseña
confirmando la actual. «Mantener sesión iniciada» emite un token de 30 días (en lugar de 8 horas).

El perfil de la barra superior despliega **Mi cuenta** y **Cerrar sesión**.
Al iniciar sesión normalmente, los clientes entran a **Catálogo**, la primera
opción de su menú lateral. Si estaban continuando una compra o consultando un
pedido, regresan a ese destino. Los administradores entran a `/admin`: el panel
conserva su menú y perfil, con el área de contenido en blanco hasta elegir una opción.
En **Mi cuenta** se editan el nombre y el correo propios; el nombre visible se
actualiza al guardar. Cambiar el correo requiere la contraseña actual, mantiene
la sesión actual y revoca las demás. El correo sigue siendo único por negocio.
El formulario personal no muestra campos de negocio ni de estado de cuenta.

El cliente autenticado conserva la barra lateral de su cuenta al navegar por
catálogo, carrito, checkout, pago e historial. La opción actual queda marcada;
en móvil el mismo menú se abre con el botón lateral. Sin sesión se muestra el login; el catálogo no tiene una vista anónima.

El administrador dispone de `/admin/usuarios` para crear, consultar, editar,
activar y desactivar administradores y despachadores de su propio negocio.
Al crear o editar una cuenta se elige su rol; la tabla muestra rol y estado.
Los clientes se registran por separado y no aparecen en esta gestión.
La cuenta conectada se edita desde **Mi cuenta**: no puede cambiar su propio
rol ni desactivarse en Usuarios, para conservar acceso administrativo.
Cada persona cambia su propia contraseña
desde **Mi cuenta**, confirmando la actual. No hay restablecimiento de contraseñas
de otras cuentas, recuperación pública, correos, acceso con Google ni registro de negocios.

Cambiar el rol, el correo o el estado de una cuenta del personal revoca los tokens
anteriores de esa cuenta.
Cambiar la contraseña propia conserva solo el token actual. El servidor valida
permisos y pertenencia; ocultar botones en React no sustituye esos controles.

El recurso gráfico de BOCATTO se guarda en
`frontend/public/brands/bocatto/auth-art.png`, basado en la referencia visual.
Solo se muestra en ese negocio; los demás utilizan una presentación genérica.

| Método y ruta bajo `/api` | Acceso |
| --- | --- |
| `POST /auth/login`, `POST /auth/register` | Público, con límite de intentos; devuelven el token Bearer en `meta.token` |
| `GET /auth/me`, `POST /auth/logout`, `PUT /auth/password` | Cuenta activa del negocio |
| `POST /auth/handoff` | Dominio central, personal con sesión: entrega el código de un solo uso para continuar en su negocio |
| `POST /auth/exchange` | Subdominio del negocio: cambia ese código por un token propio (límite de uso) |
| `PATCH /auth/profile` | Cuenta activa: edita nombre y correo propios; cambiar correo exige contraseña actual |
| `GET /users`, `POST /users`, `GET /users/{user}`, `PATCH /users/{user}` | Administrador: personal de su negocio con rol Administrador o Despachador |

`GET /api/tenant` devuelve únicamente el nombre y el slug del negocio del host.
Por ejemplo, `http://{slug}.localhost:5173/api/tenant` requiere un negocio registrado
con ese slug. Un subdominio desconocido, reservado o el dominio central
recibe un error 404 en esta ruta. El contexto del negocio se limpia al terminar
la solicitud, incluso ante una excepción. `/api/status` sigue disponible sin un negocio.

Los modelos comerciales usan `BelongsToTenant`; se aplica a `User`, `Category`,
`Product`, `Cart`, `CartItem`, `Order` y `OrderItem`.
Sus consultas Eloquent incluyen `tenant_id` automáticamente, también para conteos,
búsquedas por ID y resolución de parámetros de rutas. Sin contexto se rechaza la
operación. Las altas reciben el negocio del contexto y las actualizaciones no
pueden trasladar registros a otro negocio. Las relaciones de compras también
utilizan claves foráneas compuestas para impedir asociaciones entre tenants.

Los seeders y procesos internos usan `TenantContext::run($tenant, $callback)` para
trabajar explícitamente con un negocio y restaurar el contexto anterior al terminar.
`UserFactory` usa ese negocio y requiere que el contexto esté establecido.
`Tenant` es el registro central sin filtro, consultado antes de identificar el subdominio.

## Catálogo y administración del menú

El catálogo es público: cualquiera lo abre en el subdominio del negocio,
`http://{slug}.localhost:5173/`, sin cuenta. Permite buscar por texto,
filtrar por categoría, precio y disponibilidad, ordenar y consultar el detalle.
El visitante ve arriba **Iniciar sesión** y **Crear cuenta** (formularios aparte, `/login` y
`/registro`) y puede armar un carrito: se guarda en su navegador y, al iniciar sesión,
pasa al carrito real del servidor, que vuelve a validar precios y disponibilidad.
Comprar (checkout, pagos y pedidos) exige una cuenta de cliente.
Los precios se presentan en USD. Los productos no disponibles no se pueden seleccionar;
los productos o categorías desactivados no aparecen en el menú de clientes.

El administrador gestiona `/admin/categorias`, `/admin/productos` y
`/admin/productos/nuevo`. Puede editar productos, cambiar disponibilidad y
retirar categorías o productos sin borrar sus registros. Los despachadores y
clientes no pueden administrar el menú. Cada producto debe usar una categoría
de su negocio; una clave foránea compuesta también lo garantiza en PostgreSQL.

El administrador gestiona su catálogo desde **Productos** y **Categorías**; con
**Abrir tienda** (botón bajo el logotipo del menú lateral) abre `/catalogo` para ver el menú como lo
ve el cliente, sin poder comprar, y vuelve con **Volver al panel**.
Los clientes autenticados consultan el catálogo y compran desde su panel.

La disponibilidad es manual, sin inventario. Los controles de promociones,
reportes y notificaciones no forman parte del catálogo.

Las imágenes opcionales admiten PNG, JPG o WEBP, hasta 5 MB y 4096 × 4096 píxeles.
El servidor valida el contenido, genera el nombre y guarda los archivos en
`backend/storage/app/private/catalog/{tenant_id}/`. Se sirven por rutas de API
que comprueban el negocio y la visibilidad; no es necesario ejecutar `storage:link`.
Las fotos se reducen a 1000 px y se guardan como WebP; `php artisan catalog:optimize-images` convierte las anteriores.
Reemplazar o quitar una imagen elimina únicamente el archivo anterior del producto.
`docker/app/uploads.ini` configura PHP para recibir estos formularios.

| Método y ruta bajo `/api` | Acceso |
| --- | --- |
| `GET /catalog/categories`, `GET /catalog/products` | Público (con límite de uso), solo lo activo del negocio |
| `GET /catalog/products/{product}`, `GET /catalog/products/{product}/image` | Público, producto visible del negocio |
| `GET/POST /admin/categories`, `GET/PATCH /admin/categories/{category}` | Administrador |
| `GET/POST /admin/products`, `GET/PATCH /admin/products/{product}` | Administrador |
| `GET /admin/products/{product}/image` | Administrador, incluye productos inactivos |

Los formularios con imagen envían `FormData`; para editar utilizan POST con
`_method=PATCH` y el token Bearer. Las rutas no permiten borrado físico del catálogo.

No hay catálogos precargados: cada negocio crea sus categorías y productos desde
su panel. Las imágenes de ejemplo se conservan en `backend/database/seeders/assets/bocatto/`
para reutilizarlas al cargar productos.

Los recursos gráficos del menú se prepararon con la herramienta integrada `imagegen`,
tomando las referencias como guía. Los PNG están en
`backend/database/seeders/assets/bocatto/`; la hamburguesa del banner se conserva
también en `frontend/public/brands/bocatto/menu-burger.png`. Solo BOCATTO utiliza
estos recursos; el segundo local tiene una presentación genérica.

Prompts de los cuatro recursos: fotografía de hamburguesa doble con ajonjolí,
lechuga, tomate y cheddar, completa y recortada sobre fondo transparente;
pizza de pepperoni con mozzarella sobre tabla de madera; salchipapas con salsas;
y vaso de cola con hielo y condensación. Las tres últimas usan fondo de restaurante
cálido y desenfocado. Composición cuadrada, producto completo, sin textos, marcas ni interfaz.

El filtro no se puede desactivar mediante `withoutGlobalScopes()`; las escrituras
masivas sin comprobaciones, como `upsert`, no están habilitadas para estos modelos.
El SQL directo (`DB::table`, `getQuery()` o conexiones de base de datos) queda fuera
de las garantías de Eloquent y no debe usarse para operaciones comerciales.
La autenticación, los roles y las policies validan también la propiedad de los
recursos. Las pruebas verifican tokens (vencimiento, revocación, otro negocio), tokens simultáneos y accesos cruzados.

## Carrito, checkout y pedidos

El cliente autenticado puede agregar productos desde el catálogo, abrir el panel lateral y
revisar `/carrito`. Permite cambiar cantidades, quitar productos y seguir comprando.
El límite es de 50 productos diferentes y 99 unidades por producto. Los importes
se calculan en el servidor con centavos enteros, utilizando el precio vigente.
Los productos no disponibles deben retirarse antes de confirmar.

Cada cuenta de cliente tiene un único carrito por negocio, conservado al cerrar
y volver a iniciar sesión. Las personas sin sesión no pueden consultar ni modificar
carritos, incluso con una cookie anterior. No existe selección anónima, mezcla
de carritos ni diálogo para elegir entre ellos.

`/checkout` requiere una cuenta de cliente activa. Solicita nombres, correo,
cédula de 10 dígitos, celular de 10 dígitos que empieza por 09, dirección y referencia.
No solicita ciudad ni consulta registros oficiales. La entrega cuesta USD 0,00.
Registrar el pedido lo deja **pendiente de pago**, conserva el carrito y todavía
no habilita su preparación. «Continuar al pago» abre `/pedidos/{id}/pagar`.
El alcance no incluye cancelaciones de pedidos pagados ni devoluciones de saldo ficticio.

La API recibe la revisión y huella del carrito, vuelve a comprobar disponibilidad
y precios, y solicita confirmar de nuevo si el resumen cambió. Cada confirmación
utiliza una clave UUID; repetirla con los mismos datos devuelve el pedido original.
Una transacción y restricciones únicas protegen frente a confirmaciones simultáneas.

`/pedidos` muestra solo el historial de la cuenta actual y `/pedidos/{id}` su detalle.
El pedido guarda nombres, precios y datos de entrega originales. «Modificar pedido»
permite volver al carrito; confirmar la edición crea otro pedido pendiente y marca
el anterior como reemplazado, conservando su información. El pedido reemplazado
no puede pagarse en el simulador.

| Método y ruta bajo `/api` | Acceso |
| --- | --- |
| `GET /cart` | Cliente activo del negocio |
| `POST /cart/items`, `PATCH/DELETE /cart/items/{product}` | Carrito propio, con revisión |
| `POST /cart/reopen` | Cliente: abre edición del pendiente actual |
| `GET /pedidos`, `GET /pedidos/{order}` | Cliente: solo sus pedidos |
| `GET /pedidos/{order}/comprobante` | Cliente: PDF del comprobante de su pedido pagado |
| `POST /pedidos` | Cliente: registra pendiente, con límite de intentos |

Las cuatro migraciones de compras se aplican con el mismo `php artisan migrate`.
No se crean pedidos ni clientes de ejemplo mediante seeders. Las pruebas PostgreSQL
cubren el conjunto implementado; también se
verificaron en navegador el flujo de compra, la elección de carrito y las vistas
de escritorio, móvil y tableta. La compilación React está comprobada.

## Pagos simulados

El cliente confirma sus datos en `/checkout` y paga el pedido pendiente en
`/pedidos/{id}/pagar`. Solo se admiten tarjetas ficticias habilitadas para BOCATTO.
El panel «Ver tarjetas ficticias disponibles para practicar» permite elegir una
y completar el formulario con datos de demostración. No hay conexión bancaria.

| Tarjetas ficticias | Saldo inicial por tarjeta |
| --- | --- |
| `9000000000000001` a `9000000000000005` y `9000000000000011` a `9000000000000020` (15 tarjetas) | USD 200,00 |
| `9000000000000006` a `9000000000000010` (5 tarjetas) | USD 0,00 |

Todas usan titular `CLIENTE DE PRUEBA`, vencimiento `12/35` y CVV ficticio `123`.
Son veinte tarjetas compartidas por los clientes de cada negocio de demostración (en Burger City el número empieza con `93`); no se crean por cuenta
ni para otros negocios. Cada pago aprobado reduce el saldo de la tarjeta elegida.
Los valores de prueba son públicos para la práctica; su validación en base de
datos usa HMAC del número y hash del CVV. No se guardan credenciales completas
en pedidos, intentos, sesiones, logs ni respuestas de error.

El pedido vence a las 24 horas desde su creación y admite tres intentos procesados.
Un formulario inválido no cuenta como intento. Repetir la misma clave y datos
recupera el resultado original; no cobra ni consume otro intento. Un rechazo
mantiene el carrito y el saldo. Se limitan las solicitudes a cinco por minuto y cliente.

Al aprobar, una transacción descuenta el saldo una vez, marca `paid` e inicia la atención en «En preparación»,
registra el estado inicial, vacía la selección comprada y muestra «Compra exitosa»
en el detalle del pedido. Recargar la confirmación no ejecuta otro cobro.
El cliente consulta ahí el estado En preparación; los controles operativos siguientes
corresponden a F07. No hay cancelaciones de pagados ni devoluciones.

| Método y ruta bajo `/api` | Acceso |
| --- | --- |
| `GET /tarjetas-pago` | Cliente activo: referencias enmascaradas y saldo del negocio |
| `POST /pedidos/{order}/pagos` | Cliente propietario, UUID de intento y límite de solicitudes |

Las tarjetas de práctica ya no se precargan: se crean por negocio cuando hagan falta.

Las pruebas incluyen solicitudes repetidas y dos procesos concurrentes sobre un
mismo pedido o una misma tarjeta en PostgreSQL, con esquemas temporales aislados.
La suite completa tiene 186 pruebas y 952 comprobaciones correctas. React compila;
el rechazo, reintento, aprobación, vaciado y confirmación se verificaron en navegador,
incluidas vistas de escritorio, móvil y tableta.

### Comprobante en PDF y cola de trabajos

Al aprobarse un pago, el pedido responde de inmediato y un trabajo en segundo plano
(`GenerateInvoice`) genera el comprobante en PDF con Dompdf. El PDF queda en el almacenamiento
privado del negocio y se descarga con **Descargar comprobante** en el detalle del pedido (cliente,
administrador y despachador). Es un comprobante informativo, sin validez tributaria.

La cola usa la base de datos (`QUEUE_CONNECTION=database`). Docker Compose incluye el servicio
`queue`, que ejecuta `php artisan queue:work`; no recarga el código solo, así que tras cambiar un
trabajo ejecuta:

```powershell
docker compose restart queue
```

Si el servicio no estuviera activo, la descarga genera el comprobante en ese momento. Los trabajos
fallidos quedan en `failed_jobs` y se reintentan hasta 3 veces.

## Atención y seguimiento de pedidos

El administrador y el despachador atienden los pedidos de su negocio desde
`/admin/pedidos` y `/pedidos` respectivamente. La pantalla muestra tarjetas de resumen
(total de pedidos, pendientes de pago, en preparación y en camino), un buscador por número
de pedido o cliente, un filtro por estado y una tabla paginada con número, cliente, fecha,
total, estado y acceso al detalle. La tabla lista todos los pedidos del negocio, incluidos
los pendientes de pago, en modo consulta. El detalle presenta los productos, los datos de
entrega, el historial de atención con su responsable y, para los pedidos pagados, el botón
que avanza su estado.

El estado avanza un paso a la vez: **En preparación → En camino → Entregado**.
Cada transición se valida en el servidor dentro de una transacción con bloqueo del pedido,
registra responsable y fecha en `order_status_history` y respeta las restricciones de la
base de datos. Un pedido entregado no admite más cambios; las transiciones salteadas o
repetidas se rechazan. El estado de pago no se modifica desde este módulo.

El despachador consulta solo lo necesario para la entrega: no recibe la cédula ni el correo
del pedido, que sí ve el administrador. Los pedidos pendientes, fallidos o reemplazados no
aparecen en la atención. El cliente consulta su estado e historial actualizados al volver a
abrir su pedido en `/pedidos/{id}`. El administrador crea cuentas de despachador desde
**Usuarios**.

| Método y ruta bajo `/api` | Acceso |
| --- | --- |
| `GET /despacho/pedidos` | Administrador o despachador: pedidos del negocio con filtro, búsqueda y resumen |
| `GET /despacho/pedidos/{order}` | Administrador o despachador: detalle de un pedido del negocio |
| `GET /despacho/pedidos/{order}/comprobante` | Administrador o despachador: PDF del comprobante de un pedido pagado |
| `PUT /despacho/pedidos/{order}/estado` | Administrador o despachador: avanza un paso (a «En camino» con repartidor), con límite de solicitudes |
| `GET /despacho/repartidores` | Administrador o despachador: repartidores activos para asignar |
| `GET /reparto/pedidos`, `GET /reparto/pedidos/{order}` | Repartidor: solo los pedidos asignados a su cuenta |
| `PUT /reparto/pedidos/{order}/estado` | Repartidor asignado: confirma la entrega («Entregado») |

Las transiciones se limitan a 60 solicitudes por minuto y cuenta. El servidor comprueba
negocio, rol y estado antes de cada cambio; ocultar botones en React no sustituye esos
controles. Las pruebas PostgreSQL cubren el flujo, el aislamiento por negocio y rol, el
datos de facturación solo en el detalle para el despachador y los cambios concurrentes. La suite completa
tiene 224 pruebas correctas. React compila; el flujo se verificó en navegador.

## Datos iniciales

BOCATTO es el nombre de la plataforma (el SaaS), no el de un negocio: su slug `bocatto`
está reservado en `backend/config/tenancy.php` y ningún negocio puede usarlo.
`DatabaseSeeder` crea al **superadministrador** de la plataforma (`PLATFORM_ADMIN_EMAIL` /
`PLATFORM_ADMIN_PASSWORD`; en local usa `superadmin@bocatto.example` y una contraseña de
desarrollo definida en el seeder; fuera de local la contraseña es obligatoria por entorno).
**Solo en local** carga además el negocio de demostración **Fast Food** (`FastFoodSeeder`):
su logo, 4 categorías, 8 productos con imagen (`backend/database/seeders/assets`), diez
tarjetas ficticias del simulador de pagos y su administrador
(`fastfood@gmail.com` / `fastfood123`, solo para desarrollo). Es repetible: no duplica
datos ni repone saldos. Para recrear el entorno local con esos datos:

```powershell
docker compose exec -T app php artisan migrate:fresh --seed --force
```

Eso borra todos los datos locales. Para cargar solo el negocio de demostración sin borrar nada: `php artisan db:seed --class=FastFoodSeeder`.
`DatabaseSeeder` también carga **la operación completa de Fast Food** (`FastFoodOperationSeeder`): 2 despachadores,
4 repartidores activos (y uno desactivado), 10 clientes con su tarjeta y 29 pedidos en todas las etapas del flujo
(14 entregados, 6 en camino, 6 en preparación, 2 por pagar y 1 con pago rechazado), con su historial, su repartidor y su
comprobante en PDF. Los nombres, correos y contraseñas están en [`Docs/DATOS_DEMOSTRACION.md`](Docs/DATOS_DEMOSTRACION.md);
para cargarlo sin borrar nada: `php artisan db:seed --class=FastFoodOperationSeeder` (si el negocio ya tiene pedidos, solo asegura las cuentas).
Lo mismo existe para **Burger City** (`BurgerCityOperationSeeder`): el mismo menú e imágenes, 2 despachadores, 3 repartidores
activos (y uno desactivado), 8 clientes y 24 pedidos. Si el negocio ya existe, conserva su perfil y su administrador.
No hay registro público de negocios. El superadministrador entra por el mismo login
central (`http://localhost:5173`) y, desde **Negocios**, registra cada negocio con sus datos
de contacto, su logo y su primera cuenta administradora, y puede suspenderlo o reactivarlo
(un negocio suspendido bloquea a su personal y a sus clientes). El código (subdominio) no
cambia una vez creado. La cuenta del superadministrador vive en la tabla `platform_admins`,
con su propia guard (`platform`) y sin pertenecer a ningún negocio.

## Producción (VPS)

El despliegue con PHP-FPM, nginx, Redis y HTTPS está en `Docs/DESPLIEGUE_VPS.md`
(`docker-compose.prod.yml`, `deploy/env.production.example`). Las causas de lentitud revisadas y
sus correcciones están en `Docs/LATENCIA.md`.

## Configuración local

| Acceso | Dirección |
| --- | --- |
| Frontend de la plataforma BOCATTO | http://localhost:5173 |
| Frontend de un negocio | http://{slug-del-negocio}.localhost:5173 |
| API local | http://localhost:8000/api/status |

El dominio base es `localhost`. La API resuelve los subdominios de los negocios
registrados. El dominio central muestra el estado de la plataforma; cada
subdominio tiene su catálogo con sesión, formularios de acceso y páginas privadas según el rol.

`backend/config/tenancy.php` define el dominio base, los dominios centrales
y los slugs reservados. Vite admite subdominios `.localhost` y conserva el
host al reenviar `/api` a Laravel. Si el equipo no resuelve esos nombres,
pueden añadirse estas entradas a `C:\Windows\System32\drivers\etc\hosts`
con un editor abierto como administrador:

```text
127.0.0.1 {slug}.localhost
```

(una línea por cada negocio, por ejemplo `127.0.0.1 mi-negocio.localhost`).

El idioma principal de Laravel es `es`, con respaldo `en`. Esto selecciona
traducciones disponibles; los mensajes de validación en español se incorporan
con los formularios. Faker utiliza `es_ES` para datos ficticios de pruebas;
esa preferencia no cambia la lógica comercial ni la cobertura de entrega.

`backend/config/business.php` define moneda USD y zona horaria comercial
`America/Guayaquil`. Laravel conserva UTC en su configuración general para
almacenar instantes; la presentación y las reglas de calendario comercial
utilizan la zona configurada. No se realiza una conversión automática de
todas las respuestas por la sola existencia de este archivo.

La autenticación no usa sesiones ni cookies. Los tokens de Sanctum se configuran en
`backend/config/sanctum.php` (`SANCTUM_TOKEN_LIFETIME` y `SANCTUM_REMEMBER_LIFETIME`, en
minutos). En producción servir todo por HTTPS.

Después de editar `.env`, ejecutar:

```powershell
docker compose exec -T app php artisan config:clear
docker compose exec -T app php artisan config:show business
docker compose exec -T app php artisan config:show tenancy
```

Las pruebas sin base multitenant usan SQLite en memoria, según `backend/phpunit.xml`.
Las de integridad y aislamiento corren en PostgreSQL con las migraciones reales del
proyecto (`TenantTestCase`) y las ejecuta el flujo de CI de `.github/workflows/ci.yml`.
El seguimiento de las fases está en `Docs/CHECKLIST.md`.
