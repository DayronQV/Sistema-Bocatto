# Arquitectura de software — Sistema-Bocatto

**Referencias:** `Requerimientos/REQUIREMENTS.md`, `DECISIONS.md` e `IMPLEMENTATION_PLAN.md`.

## 1. Descripción general

Sistema-Bocatto es el proyecto de una plataforma web multitenant
de gestión de ventas y pedidos en línea de comida rápida.

El escenario inicial comprende dos negocios independientes:
BOCATTO y un segundo local cuyo nombre está pendiente de definir.
BOCATTO identifica a uno de los negocios, no a la plataforma
completa ni a una cadena de sucursales.

El sistema permitirá que diferentes negocios utilicen una
misma plataforma, manteniendo sus datos y operaciones
de manera independiente.

La arquitectura estará orientada a la simplicidad,
seguridad, mantenibilidad y crecimiento del sistema,
evitando la incorporación de tecnologías y patrones
innecesarios.

## 2. Stack tecnológico

| Componente | Tecnología |
|---|---|
| Backend | Laravel |
| Lenguaje de programación | PHP |
| Base de datos | PostgreSQL |
| ORM | Eloquent |
| Interfaz de usuario | React 19 con JSX |
| Comunicación Laravel–React | API REST con respuestas JSON y Fetch |
| Documento HTML inicial | frontend/index.html |
| Framework CSS | Tailwind CSS |
| Seguridad de acceso | Tokens Bearer de Laravel Sanctum (sin estado), tenant desde el token o el subdominio, middleware de cuenta/rol y policies |
| Compilación de recursos | Vite |
| Gestor de dependencias PHP | Composer |
| Gestor de dependencias frontend | NPM |
| Control de versiones | Git |
| Repositorio | GitHub |

La base utiliza Laravel 13, PHP 8.4 y React 19,
Tailwind CSS 4, Vite 8, Node.js 22 y PostgreSQL 16.
Las versiones exactas de los paquetes se conservan en
`backend/composer.lock` y `frontend/package-lock.json`.

## 3. Arquitectura de la aplicación

El repositorio contendrá un backend Laravel en `backend/`
y un frontend React independiente en `frontend/`.
El backend será una única aplicación que concentra la lógica
de negocio y el acceso a PostgreSQL. No se divide en microservicios.

React consultará la API REST de Laravel mediante HTTP y JSON.
El backend conservará modelos, controladores, validaciones y
autorización; la presentación estará en React.

### 3.1. Modelo

Los modelos de Eloquent serán responsables de representar
las entidades del sistema, gestionar sus relaciones
y facilitar el acceso a la base de datos PostgreSQL.

### 3.2. Vista

Las interfaces se desarrollarán con React y Tailwind CSS
en `frontend/src/pages`. `frontend/index.html` y
`frontend/src/app.jsx` arrancan React. Las solicitudes a la API
se centralizan inicialmente en `frontend/src/services/api.js`.
Las interacciones locales se gestionan con React.

La API es sin estado y autentica con **tokens Bearer de Laravel Sanctum** (sin
sesiones ni cookies, por lo que no hay CSRF). El inicio de sesión devuelve el token
en `meta.token`; React lo guarda en `localStorage` y lo envía en la cabecera
`Authorization` (`frontend/src/services/api.js`). Las imágenes protegidas (productos
y logos) no pueden pedirse con una etiqueta `<img>`: se descargan con el token y se
muestran con URL locales (`SecureImage`). No se habilita CORS para otros orígenes.

La tabla `personal_access_tokens` (modelo `App\Models\PersonalAccessToken`) guarda por
token el `tenant_id` de la cuenta, su `auth_version` al emitirse, las abilities
(`role:{rol}` o `platform`) y su vencimiento (8 horas; 30 días con «mantener sesión»).
Solo se almacena el hash del token.

El tenant se resuelve antes de autenticar: por el subdominio (`ResolveTenant`) o, en el
dominio central, por el `tenant_id` del token (`ResolveCentralTenant`); después
`auth:sanctum` busca la cuenta dentro de ese negocio. Los middleware comprueban cuenta
activa, tenant, versión de acceso y rol; `UserPolicy` restringe los recursos
administrables. Cambiar el estado, el correo o la contraseña de una cuenta incrementa
`users.auth_version`: los tokens anteriores se rechazan incluso tras reactivar la cuenta.
Al cambiar la contraseña propia se conserva el token actual y se eliminan los demás.

`PATCH /api/auth/profile` permite editar únicamente el nombre y el correo
de la cuenta autenticada. El correo se normaliza y mantiene su unicidad por
tenant. Cambiarlo exige la contraseña actual y, dentro de una transacción con
bloqueo del usuario, rota el token recordatorio e incrementa `auth_version`.
Se conserva el token actual y se revocan los demás. React actualiza los datos
visibles con la respuesta.

Cada persona puede cambiar únicamente su propia contraseña, confirmando la
actual. No existe restablecimiento de contraseñas de otras cuentas,
recuperación pública ni envío de correos.

En desarrollo, React se sirve en el puerto 5173 y Laravel en el
8000. El proxy de Vite reenvía `/api` a Laravel, conservando el
host solicitado. En producción se deberá configurar el servidor
web para servir `frontend/dist` y reenviar `/api` al backend;
el proxy de desarrollo de Vite no sustituye esa configuración.

### 3.3. Controlador

Los controladores serán responsables de recibir las
solicitudes HTTP, coordinar las operaciones del sistema
y devolver las respuestas JSON de la API, con los códigos HTTP
correspondientes. Los futuros recursos de negocio utilizarán
controladores y API Resources según sus necesidades.

La lógica de negocio compleja podrá separarse en servicios
cuando sea necesario, evitando sobrecargar los controladores.

## 4. Arquitectura Multitenant

La plataforma utilizará una arquitectura Multitenant que permitirá
gestionar diferentes negocios dentro de una misma aplicación.

Cada negocio será considerado un tenant independiente.

BOCATTO será un tenant y el segundo local será otro. Cada uno
tendrá sus propios usuarios, catálogo, carritos, pedidos y pagos.
Las pruebas iniciales deberán comprobar el aislamiento entre
ambos; el diseño permitirá incorporar negocios adicionales.

La organización multitenant utiliza:

- Una única aplicación Laravel.
- Una base de datos PostgreSQL compartida.
- Tablas compartidas entre negocios, con registros asociados al tenant.
- Identificación de los registros asociados a cada negocio
  mediante tenant_id.
- Middlewares para identificar y validar el contexto
  del tenant.
- Consultas Eloquent restringidas al tenant correspondiente.
- Contexto por solicitud en `TenantContext`, establecido por el middleware y limpiado al terminar.
- Modelos comerciales con `BelongsToTenant` y `TenantBuilder` para filtrar consultas y verificar escrituras.
- Policies para controlar el acceso a los recursos.

El registro de un nuevo negocio creará un tenant y sus datos iniciales;
no creará otra base de datos ni un conjunto de tablas por negocio.
Las migraciones modificarán la estructura compartida una sola vez.
La aplicación no tendrá un límite fijo de dos negocios. Su capacidad
operativa dependerá de la carga, el diseño y los recursos disponibles,
y deberá validarse mediante las pruebas de rendimiento acordadas.

El campo `tenant_id` no proporciona aislamiento por sí solo: los
controles anteriores deberán implementarse y probarse en F02 y en
las fases que incorporen recursos de negocio.

El sistema deberá garantizar que ningún administrador
pueda consultar o modificar información perteneciente
a otro negocio sin autorización.

El aislamiento de datos deberá aplicarse en el servidor
y no depender únicamente de la interfaz de usuario.

Cada negocio se identificará mediante un subdominio basado
en un slug único. El proveedor dará de alta el negocio y su
administrador inicial mediante datos definidos en seeders,
cargados en una sola transacción sin preguntas interactivas.
Entregará al dueño sus credenciales
y dirección de acceso. No habrá registro público de negocios.
El dominio central no habilitará operaciones privadas de los
tenants ni un panel de superadministrador.

Las cuentas serán independientes por negocio. El correo
normalizado será único dentro de cada tenant y podrá
repetirse en otros negocios. El registro, la autenticación,
la edición del perfil y las sesiones deberán respetar
esa separación.

Los roles autenticados serán administrador, despachador
y cliente. El administrador gestionará catálogo, usuarios del personal
y pedidos; el despachador solo consultará y atenderá pedidos
pagados; el cliente solo podrá comprar y consultar sus
propios datos y pedidos. El catálogo y sus imágenes son públicos (solo lectura, productos y categorías activos del negocio,
con límite de uso); el carrito del servidor, el checkout, los pagos y los pedidos requieren una cuenta
de cliente. Un visitante arma su carrito en su navegador y se traslada al del servidor al iniciar sesión.
El login de la tienda (`POST /api/auth/login` en el subdominio) acepta solo clientes; el personal entra únicamente por el acceso central.
El personal, tras entrar por el acceso central, continúa en la dirección de su negocio: `POST /api/auth/handoff`
(central, con sesión) entrega un código de un solo uso de 60 segundos y `POST /api/auth/exchange` (negocio)
lo cambia por un token propio y cierra el del acceso central; el código no es el token y se quita de la URL.

Usuarios (`/admin/usuarios` en React y `/api/users` en la API) administra
solo administradores y despachadores, con roles definidos y sin gestionar
clientes. Los cambios de personal se serializan por negocio mediante un
bloqueo del tenant, seguido de la comprobación actual del administrador y
el bloqueo de la cuenta editada. Un administrador no puede modificar su
propio acceso en este módulo. Cambiar rol, correo o estado revoca sesiones
y cookies recordatorias anteriores. El registro público continúa creando
únicamente clientes.

El contexto del tenant deberá validarse y limpiarse en cada
solicitud o proceso que lo utilice, incluidas las solicitudes
de la API REST. No se admitirán operaciones comerciales sin
tenant válido ni se aceptará libremente el tenant_id enviado
por el navegador. La pertenencia y los permisos se comprobarán
en el servidor para todos los roles.

Los procesos internos y seeders establecerán explícitamente el negocio mediante
`TenantContext::run`, que restaura el contexto al terminar o fallar. `Tenant` se
mantiene como registro central sin filtro; los modelos de datos de negocio deben
usar `BelongsToTenant`. Las consultas comerciales no utilizarán SQL directo ni
desactivarán el filtro. Las rutas que resuelven modelos por ID identificarán el
tenant antes de ejecutar esa resolución.

## 5. Organización del código

Se respetará la estructura convencional de Laravel,
organizando el código según sus responsabilidades.

- Models: entidades y relaciones de la base de datos.
- Controllers: gestión de solicitudes HTTP.
- Middleware: autenticación y contexto multitenant.
- Requests: validación de datos.
- Policies: autorización de operaciones.
- Services: lógica de negocio que requiera separación.
- frontend/src/pages: páginas React.
- frontend/src/components: componentes React reutilizables cuando se necesiten.
- frontend/src/services: solicitudes HTTP a la API.
- backend/routes/api.php: endpoints de la API REST.
- Migrations: estructura de la base de datos.
- Seeders: datos iniciales y de prueba.
- Factories: generación de datos para pruebas.
- Tests: pruebas automatizadas.

Solo se crearán directorios y clases cuando exista
una necesidad real dentro del proyecto.

## 6. Estructura general

El catálogo público consulta `/api/catalog/categories` y `/api/catalog/products`.
La administración utiliza `/api/admin/categories` y `/api/admin/products`, con
sesión activa, rol administrador y policies. `Category` y `Product` utilizan
el mismo aislamiento Eloquent por negocio que las cuentas. La asociación entre
producto y categoría también se protege mediante una clave foránea compuesta.

Las imágenes se validan como PNG/JPG/WEBP de hasta 5 MB y 4096 × 4096 píxeles,
con nombres generados y carpetas privadas por tenant. `CatalogImages` sirve los
archivos por la API después de comprobar visibilidad o permisos administrativos.
El navegador no recibe ni elige rutas internas. La categoría inactiva retira sus
productos de la oferta sin alterar su disponibilidad manual ni borrar registros.

Las fotos se reducen a 1000 px y se guardan en WebP al subirlas. Una dirección con la versión vigente
(`?v=`, la que entrega el catálogo) se guarda una semana en el navegador; sin versión, o con una vieja,
la caché es privada con revalidación obligatoria y ETag: la API comprueba el negocio y la visibilidad
antes de responder HTTP 304 sin contenido. Las imágenes administrativas mantienen `no-store`. El entorno de desarrollo
guarda `vendor` en un volumen Docker, usa OPcache con comprobación de cambios
y cuatro procesos PHP para atender solicitudes simultáneas.

Laravel y React tienen sus dependencias y herramientas en carpetas
separadas. Docker Compose coordina ambos entornos y PostgreSQL.

```text
Sistema-Bocatto/
├── backend/
│   ├── app/
│   ├── bootstrap/
│   ├── config/
│   ├── database/
│   ├── public/
│   ├── routes/api.php
│   ├── storage/
│   ├── tests/
│   ├── artisan
│   ├── composer.json
│   └── .env.example
├── frontend/
│   ├── src/
│   │   ├── pages/
│   │   ├── services/
│   │   ├── styles/
│   │   └── app.jsx
│   ├── index.html
│   ├── package.json
│   └── vite.config.js
├── docker/app/Dockerfile        imagen de desarrollo
├── docker/prod/Dockerfile       imagen multi-etapa sin root (despliegue)
├── Docs/
├── compose.yaml                 despliegue endurecido local
├── compose.dev.yaml             desarrollo
├── docker-compose.prod.yml      VPS
└── README.md
```

Esta estructura es orientativa y deberá ajustarse
conforme avance la implementación.

## 7. Base de datos

Se utilizará PostgreSQL como sistema gestor de base
de datos relacional.

La gestión de la base de datos se realizará mediante
las migraciones y el ORM Eloquent de Laravel.

Se deberán aplicar:

- Claves primarias y foráneas.
- Restricciones de integridad.
- Relaciones entre entidades.
- Índices según las necesidades de consulta.
- Transacciones para operaciones críticas.
- Tipos de datos adecuados para importes monetarios.
- Aislamiento de información entre tenants.

El diseño detallado de las tablas, atributos y relaciones
se documentará en DATABASE.md.

## 8. Seguridad

La seguridad deberá mantenerse durante todas las fases
del desarrollo.

Se utilizarán los mecanismos de seguridad de Laravel
y se deberán considerar los siguientes aspectos:

- Autenticación y autorización de usuarios.
- Almacenamiento seguro de contraseñas mediante hash.
- Protección contra CSRF, XSS e inyección SQL.
- Validación de datos en el servidor.
- Protección de rutas mediante middlewares.
- Control de acceso mediante policies.
- Aislamiento de datos entre tenants.
- Protección de datos personales y de facturación.
- Uso de variables de entorno para credenciales.
- Uso de HTTPS en producción.

Los importes de pedidos y pagos deberán calcularse
y verificarse en el servidor.

Solo se admitirán tarjetas ficticias expresamente habilitadas
para demostración. Los datos de validación de prueba deberán
permanecer protegidos. No se guardarán números completos ni
CVV en pedidos, pagos, logs, sesiones o respuestas de error;
se conservarán referencias internas y datos enmascarados
cuando sean necesarios. No se admitirán datos bancarios reales.

## 9. Pagos simulados y flujo del pedido

La primera versión utilizará un simulador interno de pagos
con tarjetas ficticias predefinidas y saldos de prueba.
No se integrarán proveedores externos ni se efectuarán
cobros con dinero real (RF-11 y RF-12).

El simulador se separará de las vistas y controladores
mediante un servicio cuando corresponda. Validará en el
servidor la tarjeta de prueba, titular, vencimiento, CVV
ficticio y saldo disponible, utilizando el total calculado
por la aplicación. Los datos de prueba se provisionarán
mediante seeders o fixtures, sin un panel de tarjetas.

`DemoPayments` opera dentro de la transacción de `ShoppingCart` y bloquea
usuario, carrito, pedido, productos, categorías y tarjeta en un orden consistente.
El seeder carga diez tarjetas solo en BOCATTO, cinco con USD 100 iniciales
y cinco con USD 0, con saldo compartido entre sus clientes de prueba.
No carga tarjetas de otros negocios ni repone saldos existentes.
La base conserva HMAC del número, hash del CVV y una huella HMAC del intento;
las claves HMAC derivan de APP_KEY, conservada fuera del repositorio.

Un pendiente admite tres intentos procesados y vence a las 24 horas de su creación.
La expiración se verifica al consultar y pagar, sin borrado automático.

Al aprobarse un pago se encola `GenerateInvoice` (cola `database`, tras confirmar la transacción). El
trabajo fija el negocio con `TenantContext::run`, genera con Dompdf el comprobante del pedido y lo guarda
en el almacenamiento privado (`invoices/{tenant_id}/`). Reintenta 3 veces. El cliente lo descarga en
`GET /api/pedidos/{order}/comprobante` y el personal en `GET /api/despacho/pedidos/{order}/comprobante`; si el
trabajo aún no corrió, la descarga lo genera en el momento. En Docker, el servicio `queue` ejecuta
`php artisan queue:work`.
Las repeticiones de una clave devuelven su resultado original; los índices únicos
y bloqueos evitan descuentos duplicados. Un fallo técnico revierte intento, saldo,
pedido, historial y vaciado del carrito. El pago se limita además a cinco
solicitudes por minuto y cliente.

El flujo será: registro o inicio de sesión → catálogo → carrito
→ checkout → pago simulado → confirmación
de compra → atención y seguimiento del pedido.

Cada carrito y pedido pertenecerá a un único negocio.
Cada cliente tiene un único carrito por negocio que conserva
su selección al cerrar y volver a iniciar sesión. No existe
carrito anónimo ni elección entre selecciones.
Antes de confirmar, el servidor comprobará
precios y disponibilidad y solicitará una nueva confirmación
si han cambiado. El checkout recogerá datos de facturación
y entrega: nombres, correo, cédula de 10 dígitos, celular de
10 dígitos que comience con 09, dirección y referencia, sin ciudad.
La validación será de formato, sin consultar registros oficiales.
El formulario de tarjeta ficticia se integra en F06.
La entrega será exclusivamente a domicilio y gratuita;
no se emitirán facturas electrónicas ni fiscales.

`ShoppingCart` utiliza exclusivamente la cuenta autenticada
y bloquea usuario y carrito durante las
operaciones. `CartSummary` calcula los importes con centavos enteros
y genera una huella del resumen. React envía esa huella y la revisión
del carrito; las solicitudes desactualizadas reciben un conflicto 409.
`Checkout` bloquea productos y categorías, verifica el resumen y guarda
pedido y detalles en una transacción. La clave de confirmación UUID
y las restricciones únicas impiden duplicar una misma confirmación.

`/api/cart` permite operar únicamente sobre la selección propia de
una cuenta de cliente activa. `/api/pedidos` requiere una cuenta de cliente activa;
`OrderPolicy` y el filtro de propietario limitan la consulta a sus pedidos.
Los cuatro modelos de compras usan `BelongsToTenant` y relaciones con
claves foráneas compuestas. React presenta `/carrito`, `/checkout`,
`/pedidos` y `/pedidos/{id}`; los roles administrativos no compran.

El pedido se registrará inicialmente pendiente de pago,
con productos, cantidades, precios y datos históricos que
no cambiarán al modificar el catálogo. Una aprobación
descontará el saldo ficticio una sola vez, marcará el pago
como Pagado y habilitará el pedido en «En preparación». Solo
entonces se vaciará el carrito y se mostrará la confirmación
con el número, resumen, total y acceso al seguimiento.
Un rechazo permitirá reintentar el pago del mismo pedido
según la política acordada, sin habilitar su atención.

Un cliente podrá volver al carrito para modificar su pendiente.
Al confirmar, el pedido anterior conservará su instantánea con
`superseded_at`, y el nuevo será el único pendiente vigente del carrito.
También podrá corregir los datos de entrega mediante una nueva revisión.
El pago rechazará pedidos reemplazados. Registrar un pendiente todavía
no vacía el carrito ni representa una compra pagada.

Las operaciones críticas utilizarán transacciones,
restricciones de integridad y control de concurrencia
para evitar pedidos o cobros duplicados,
incluso ante solicitudes repetidas o simultáneas.
Se registrarán referencias, tenant, pedido, importe,
fecha y resultado, sin datos sensibles de tarjeta.

Los estados de pago y atención se mantendrán separados.
El administrador y el despachador podrán avanzar pedidos
pagados por En preparación → En camino → Entregado,
registrando fecha y usuario. El cliente consultará el estado
de sus propios pedidos, sin exigir GPS ni tiempo real.
El despachador accederá solo a los datos necesarios para
la atención y entrega, sin modificar pagos ni acceder a
datos fiscales innecesarios.

La pantalla de pago se abre en `/pedidos/{id}/pagar`. Tras aprobar, el cliente
consulta la confirmación, referencia enmascarada y estado En preparación en el detalle.
Los pendientes vencidos o sin intentos permiten volver al carrito y confirmar
un nuevo pedido, conservando el historial anterior.

## 10. Pruebas

El sistema contará con pruebas unitarias y funcionales
para verificar los procesos esenciales.

Se priorizarán las pruebas de:

- Autenticación y autorización.
- Aislamiento multitenant.
- Gestión de productos y categorías.
- Procesamiento de pedidos.
- Cálculo de importes.
- Verificación de pagos.
- Integridad de las operaciones.
- Cuentas con el mismo correo en negocios distintos,
  cambio de contraseña propia y bloqueo de cuentas desactivadas.
- Persistencia del carrito de la cuenta entre sesiones y rechazo
  de precios manipulados o productos de otro negocio.
- Aprobación y rechazo de tarjetas ficticias, concurrencia,
  reintentos y ausencia de datos sensibles en registros.
- Transiciones de atención válidas y prohibición de atender pedidos sin pago.

Las pruebas de integración con PostgreSQL deberán
verificar las restricciones y el aislamiento de datos.

## 11. Principios de desarrollo

- Mantener una arquitectura sencilla y organizada.
- Respetar las convenciones de Laravel.
- Aplicar separación de responsabilidades.
- Evitar la duplicación de código.
- Reutilizar componentes cuando sea conveniente.
- Priorizar la legibilidad y mantenibilidad.
- Evitar dependencias innecesarias.
- No implementar funcionalidades fuera del alcance.
- Evitar la sobreingeniería.

## 12. Restricciones arquitectónicas

- El sistema funcionará exclusivamente en línea.
- No se implementarán ventas presenciales ni puntos de venta.
- No se integrarán pasarelas externas ni cobros reales.
- No se implementarán cancelaciones de pedidos pagados, devoluciones ni reembolsos de saldo ficticio.
- No se implementarán promociones, descuentos, reportes,
  estadísticas de ventas, caja, inventario cuantitativo,
  insumos, recetas, proveedores, nómina ni contabilidad.
- No se emitirán facturas electrónicas ni fiscales. Sí hay un comprobante informativo en PDF por pedido
  pagado, sin validez tributaria.
- No se implementarán notificaciones automáticas por correo, SMS,
  push ni centro de notificaciones. La cola de trabajos se usa solo para generar
  comprobantes en PDF. La confirmación y el seguimiento se consultan
  en pantalla. No habrá recuperación de contraseñas ni restablecimiento de
  acceso por el administrador; solo cambio propio con la contraseña actual.
- La disponibilidad de productos será manual, sin conteo de stock,
  movimientos de inventario ni reservas o descuentos de existencias.
- No habrá retiro en local, cargos de envío, gestión
  de repartidores, rutas, GPS ni personalización avanzada
  de alimentos.
- No se desarrollarán aplicaciones móviles nativas.
- No se utilizarán microservicios.
- El frontend React se comunica con Laravel exclusivamente mediante la API REST.
- No se incorporarán patrones arquitectónicos complejos
  sin una necesidad justificada.
- Los detalles de negocio de PV-04 se especifican
  antes de implementar los procesos correspondientes.

## 13. Documentación relacionada

- Requerimientos/REQUIREMENTS.md: requerimientos del sistema.
- DECISIONS.md: definiciones funcionales y técnicas del sistema.
- DATABASE.md: diseño de la base de datos.
- IMPLEMENTATION_PLAN.md: fases de implementación.
- CHECKLIST.md: seguimiento del desarrollo.
- PROJECT_MAP.md: estructura real del código.
- AGENTS.md: instrucciones para los agentes de IA.

La arquitectura deberá mantenerse alineada con los
requerimientos y las definiciones del sistema.
