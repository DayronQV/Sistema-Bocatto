# Sistema-Bocatto — Modelo de base de datos

**Motor:** PostgreSQL 16. **Aplicación:** Laravel. **Estrategia:** una base y tablas compartidas con aislamiento por `tenant_id`.

El modelo cubre negocios, usuarios, catálogo, carrito, pedidos y pagos ficticios. No incluye inventario, notificaciones, facturas PDF, promociones, caja, pasarelas bancarias, cancelaciones de pedidos pagados ni devoluciones de saldo. Los dos negocios de demostración no limitan el número de tenants.

## 1. Puntos que deben concretarse antes de implementar

Los siguientes puntos afectan al diseño. Las propuestas indicadas no constituyen requisitos de negocio confirmados.

| Punto | Efecto en el modelo |
| --- | --- |
| **PV-04: operación y retención.** No existen metas definitivas de carga, conservación ni recuperación. | Dimensionar índices y respaldos con datos representativos. No programar borrados automáticos de pedidos, usuarios o pagos sin esta especificación. |

Las migraciones de `tenants` y `users` definen la pertenencia al negocio y el correo único por tenant. La autenticación utiliza tokens de Laravel Sanctum (`personal_access_tokens`, con `tenant_id` y `auth_version`). Cada persona puede cambiar su propia contraseña confirmando la actual. No existe recuperación ni restablecimiento de contraseñas de otras cuentas.

## 2. Vista general

Se proponen **11 tablas de negocio**. Los roles se guardan en `users`; los datos de facturación y entrega, en `orders`. No se necesitan tablas adicionales de roles, direcciones, facturas o devoluciones para este alcance.

```mermaid
erDiagram
    tenants ||--o{ users : pertenece
    tenants ||--o{ categories : organiza
    categories ||--o{ products : agrupa
    users o|--o| carts : posee
    carts ||--o{ cart_items : contiene
    products ||--o{ cart_items : selecciona
    users ||--o{ orders : compra
    carts ||--o{ orders : origina
    orders ||--|{ order_items : contiene
    products ||--o{ order_items : referencia
    orders ||--o{ payment_attempts : registra
    tenants ||--o{ demo_cards : habilita
    demo_cards o|--o{ payment_attempts : utiliza
    orders ||--o{ order_status_history : registra
    users ||--o{ order_status_history : realiza
```

Todas las entidades comerciales pertenecen a un tenant, aunque el diagrama omita algunas líneas para facilitar la lectura. Una tarjeta puede no identificarse en un intento rechazado. Cada carrito operativo pertenece a una cuenta de cliente.

## 3. Convenciones

- Todas las tablas tienen `id bigint` autoincremental como PK. Es la clave utilizada por Eloquent, sin claves primarias compuestas.
- Excepto `tenants`, todas tienen `tenant_id bigint NOT NULL` con FK a `tenants.id`.
- Todas tienen `created_at` y `updated_at` de tipo `timestamptz NOT NULL`, salvo `order_status_history`, que solo necesita `created_at`.
- En las tablas siguientes, **los campos son obligatorios salvo indicación de NULL**. Las columnas comunes anteriores no se repiten.
- Importes: `numeric(12,2)`, nunca `float` ni cálculos monetarios con números binarios de punto flotante. Validar máximo dos decimales antes de guardar. Moneda fija USD.
- Instantes almacenados en UTC; presentación y reglas de calendario comercial en `America/Guayaquil`. Los vencimientos de tarjeta usan `date`.
- Estados y roles: `varchar` con `CHECK`, sin tablas de catálogo ni tipos ENUM nativos adicionales.
- Catálogo y cuentas se desactivan mediante indicadores; no se utiliza borrado lógico genérico ni borrado físico desde la interfaz.

## 4. Tablas y columnas

### 4.1. `tenants` — Negocios

| Campo | Tipo | Regla o finalidad |
| --- | --- | --- |
| `name` | `varchar(150)` | Nombre comercial no vacío. |
| `slug` | `varchar(63)` | Único global, minúsculas; identifica el subdominio. |

Validar `slug` con `^[a-z0-9]+(-[a-z0-9]+)*$` y reservar los nombres del dominio central en Laravel. Los datos del negocio y su administrador inicial se definen en seeders y se cargan en una transacción, sin preguntas interactivas. La carga repetida conserva las cuentas y contraseñas existentes. No existe un alta pública de negocios ni un rol de superadministrador en `users`.

### 4.2. `users` — Cuentas de los tres roles

| Campo | Tipo | Regla o finalidad |
| --- | --- | --- |
| `name` | `varchar(150)` | Nombre de la persona. |
| `email` | `varchar(254)` | Normalizado con minúsculas y sin espacios exteriores. |
| `password` | `varchar(255)` | Hash de contraseña; nunca texto claro. |
| `role` | `varchar(16)` | `admin`, `dispatcher` o `customer`; predeterminado y alta pública: `customer`. |
| `is_active` | `boolean` | Predeterminado `true`. Una cuenta desactivada no puede operar. |
| `auth_version` | `integer` | Predeterminado `1`. Se incrementa para invalidar sesiones al cambiar credenciales, rol o estado; nunca se recibe del navegador. |

`UNIQUE (tenant_id, email)`, sin unicidad global de correo. Un negocio tiene muchas cuentas; cada cuenta pertenece exactamente a uno. `remember_token` permite mantener sesión y se rota al revocar accesos. `email_verified_at` se conserva como campo base de Laravel, sin verificación ni envío de correos.

Usuarios administra únicamente las cuentas con rol `admin` o `dispatcher` del tenant actual. Los roles son definidos por el sistema; no se requieren tablas adicionales de roles o permisos. La propia cuenta administradora no puede desactivarse ni cambiar de rol desde ese módulo. Las modificaciones del personal se ordenan bloqueando primero el tenant y comprobando los permisos actuales del administrador antes de guardar.

### 4.3. `categories` — Organización del catálogo

| Campo | Tipo | Regla o finalidad |
| --- | --- | --- |
| `name` | `varchar(100)` | Nombre no vacío. |
| `is_active` | `boolean` | Predeterminado `true`; permite retirar la categoría de la oferta. |

No imponer unicidad de nombre como regla de negocio no especificada. Una categoría desactivada impide comprar sus productos, aunque alguno conserve disponibilidad manual.

### 4.4. `products` — Productos

| Campo | Tipo | Regla o finalidad |
| --- | --- | --- |
| `category_id` | `bigint` | Categoría del mismo tenant. |
| `name` | `varchar(150)` | Nombre no vacío. |
| `description` | `text` | Descripción; NULL si no se proporciona. |
| `price` | `numeric(12,2)` | Mayor que cero. |
| `image_path` | `varchar(500)` | Ruta del archivo validado; NULL si no tiene imagen. |
| `is_active` | `boolean` | Predeterminado `true`; desactivación administrativa. |
| `is_available` | `boolean` | Disponibilidad manual. No representa stock. |

Un producto se compra únicamente si está activo y disponible y su categoría está activa. No almacenar cantidades de existencias ni imágenes binarias en la base.

### 4.5. `carts` — Carritos de clientes

| Campo | Tipo | Regla o finalidad |
| --- | --- | --- |
| `user_id` | `bigint` | Cliente del mismo tenant; obligatorio para todo carrito creado por la aplicación. |
| `guest_token_hash` | `char(64)`, NULL | Campo técnico sin uso operativo; no identifica ni autoriza carritos. |
| `revision` | `bigint` | Predeterminado `1`; aumenta al modificar o vaciar la selección, o al editar un pedido pendiente. |

`UNIQUE (tenant_id, user_id)` mantiene un carrito por cuenta y negocio. La aplicación siempre asigna el cliente autenticado, sin aceptar un propietario desde el navegador. El esquema conserva `guest_token_hash` y sus restricciones por compatibilidad con las migraciones existentes; no se emite una cookie de carrito ni se recuperan selecciones mediante ese campo.

La selección se conserva entre sesiones. Otra cuenta recibe únicamente su propio carrito. Las modificaciones bloquean el usuario y el carrito y comprueban su revisión para rechazar operaciones desactualizadas.

### 4.6. `cart_items` — Selección del carrito

| Campo | Tipo | Regla o finalidad |
| --- | --- | --- |
| `cart_id` | `bigint` | Carrito del mismo tenant. |
| `product_id` | `bigint` | Producto del mismo tenant. |
| `quantity` | `integer` | Entre 1 y 99. |

`UNIQUE (tenant_id, cart_id, product_id)`. Una línea por producto. No persistir precios ni totales del carrito: consultar el catálogo y recalcular en el servidor. El checkout vuelve a validar precios y disponibilidad.

Se admiten hasta 50 productos distintos por carrito. Las escrituras validan su revisión para evitar sobrescribir cambios de otra pestaña. Los importes se calculan con centavos enteros y se exponen como cadenas decimales; una huella del resumen permite detectar cambios antes de confirmar.

### 4.7. `orders` — Pedido y datos históricos del checkout

| Campo | Tipo | Regla o finalidad |
| --- | --- | --- |
| `customer_id` | `bigint` | Cliente del mismo tenant. |
| `cart_id` | `bigint` | Carrito que originó el pedido, del mismo tenant. |
| `cart_revision` | `bigint` | Versión de la selección confirmada; positiva. |
| `checkout_key` | `uuid` | Clave de idempotencia de la confirmación. |
| `request_hash` | `char(64)` | Huella de los datos normalizados del checkout, sin datos de tarjeta. |
| `payment_status` | `varchar(16)` | `pending`, `paid` o `failed`. Inicial: `pending`. |
| `fulfillment_status` | `varchar(16)` | `preparing`, `on_way` o `delivered`; NULL antes del pago. |
| `total` | `numeric(12,2)` | Mayor que cero; suma de los detalles, calculada por Laravel. |
| `billing_name` | `varchar(180)` | Nombres y apellidos del cliente al comprar. |
| `billing_email` | `varchar(254)` | Correo facilitado para ese pedido. |
| `document_number` | `varchar(10)` | Cédula de 10 dígitos, conservando ceros iniciales. Validación de formato sin consulta oficial. |
| `delivery_phone` | `varchar(10)` | Celular de 10 dígitos que comienza con 09. |
| `delivery_address` | `varchar(255)` | Dirección de entrega. |
| `delivery_reference` | `varchar(255)` | Referencia del domicilio. |
| `superseded_at` | `timestamptz` NULL | Fecha en que otro pedido confirmado reemplaza este pendiente. No modifica sus datos históricos. |
| `invoice_number` | `varchar(20)` NULL | Número del comprobante (`F-` + id del pedido con 8 dígitos). Se asigna al generarlo; único por negocio. |
| `invoice_path` | `varchar(255)` NULL | Ruta privada del PDF (`invoices/{tenant_id}/{número}.pdf`). |
| `invoice_issued_at` | `timestamptz` NULL | Momento en que se generó el comprobante. |

Unicidades: `(tenant_id, customer_id, checkout_key)` y `(tenant_id, cart_id, cart_revision)`. La primera permite repetir una solicitud; la segunda impide duplicar la compra de la misma selección usando otra clave. El `id` sirve como número de pedido, sin contador adicional por negocio.

Un índice único parcial sobre `(tenant_id, cart_id)` limita a un pendiente vigente por carrito: estados `pending/failed` y `superseded_at IS NULL`. No se almacena ciudad ni tipo de documento porque se utiliza únicamente cédula. El cliente consulta solo sus pedidos; administradores y despachadores no utilizan el checkout de clientes.

Los datos de cliente, entrega e importes constituyen una **instantánea inmutable** de la compra. No se actualizan al editar cuentas o productos. No almacenar subtotal y envío redundantes: el subtotal coincide con `total` y el envío es siempre USD 0,00. El comprobante en PDF es una vista informativa de esa instantánea; no es una factura electrónica autorizada.

### 4.8. `order_items` — Productos comprados

| Campo | Tipo | Regla o finalidad |
| --- | --- | --- |
| `order_id` | `bigint` | Pedido del mismo tenant. |
| `product_id` | `bigint` | Referencia al producto del mismo tenant. |
| `product_name` | `varchar(150)` | Copia del nombre al confirmar la compra. |
| `unit_price` | `numeric(12,2)` | Precio aplicado, mayor que cero. |
| `quantity` | `integer` | Entre 1 y 99, como la selección confirmada. |

`UNIQUE (tenant_id, order_id, product_id)`. El importe de línea se calcula como `unit_price * quantity`; no necesita otra columna. Un pedido debe tener al menos una línea. Los detalles quedan inmutables después del checkout, incluido cuando cambia el catálogo.

### 4.9. `demo_cards` — Tarjetas ficticias del simulador

BOCATTO dispone de diez tarjetas compartidas: cinco con USD 100 iniciales y cinco con USD 0, sin pertenencia a clientes. Se conserva `tenant_id` para impedir el uso desde otro negocio; el seeder no carga tarjetas para otros tenants. No hay interfaz para administrarlas ni reponer saldo. Los números ficticios van de `9000000000000001` a `9000000000000010`; titular CLIENTE DE PRUEBA, vencimiento 12/35 y CVV ficticio 123.

| Campo | Tipo | Regla o finalidad |
| --- | --- | --- |
| `number_digest` | `char(64)` | HMAC-SHA-256 del número ficticio normalizado, para encontrar el fixture sin guardar el número completo. |
| `last_four` | `char(4)` | Últimos cuatro dígitos ficticios para mostrar una referencia enmascarada. |
| `holder_name` | `varchar(150)` | Titular exclusivamente ficticio del fixture. |
| `expires_on` | `date` | Fecha de vencimiento definida por el fixture. |
| `cvv_hash` | `varchar(255)` | Hash del CVV ficticio; no se devuelve en respuestas. |
| `balance` | `numeric(12,2)` | Saldo ficticio no negativo. |
| `is_active` | `boolean` | Tarjeta habilitada para la demostración. |

`UNIQUE (tenant_id, number_digest)`. La clave HMAC deriva de APP_KEY, fuera de la base y del repositorio. Los seeders contienen únicamente fixtures ficticios, nunca credenciales reales. Repetirlos conserva saldos, vencimientos y estados existentes. Validar titular, vencimiento, CVV y saldo dentro del servicio; limitar intentos. Las credenciales no se incluyen en logs, sesiones ni registros comerciales.

### 4.10. `payment_attempts` — Resultado de cada intento de pago

| Campo | Tipo | Regla o finalidad |
| --- | --- | --- |
| `order_id` | `bigint` | Pedido del mismo tenant. |
| `demo_card_id` | `bigint` | Tarjeta de prueba del mismo tenant; NULL si no se identifica una tarjeta válida. |
| `request_key` | `uuid` | Idempotencia del intento; una clave nueva para un reintento deliberado. |
| `request_digest` | `char(64)` | HMAC de los datos normalizados; detecta reutilización de clave con otros datos sin conservar el formulario. |
| `attempt_number` | `smallint` | Entre 1 y 3; único dentro del pedido. |
| `outcome` | `varchar(16)` | `approved` o `declined`; resultado definitivo del intento. |
| `result_code` | `varchar(40)` | Código controlado: aprobado, saldo insuficiente, datos inválidos, etc.; sin payload ni detalles sensibles. |
| `amount` | `numeric(12,2)` | Mayor que cero; debe coincidir con el total del pedido. |

El `id` es la referencia interna del intento. `UNIQUE (tenant_id, order_id, request_key)` permite devolver el mismo resultado ante una repetición. `UNIQUE (tenant_id, order_id, attempt_number)` evita duplicar el número de intento. Un índice único parcial permite **como máximo un intento aprobado por pedido**. Un intento aprobado exige tarjeta identificada; uno rechazado no descuenta saldo. Los formularios inválidos no crean filas; la repetición idempotente no consume un intento.

### 4.11. `order_status_history` — Historial de atención

| Campo | Tipo | Regla o finalidad |
| --- | --- | --- |
| `order_id` | `bigint` | Pedido del mismo tenant. |
| `actor_id` | `bigint` | Cuenta responsable, del mismo tenant. |
| `from_status` | `varchar(16)` | Estado previo; NULL en la entrada inicial a `preparing`. |
| `to_status` | `varchar(16)` | Estado de atención resultante. |

Registros de solo inserción, con los mismos estados de atención de `orders`. La aprobación genera la entrada inicial a `preparing`, atribuida al cliente que confirmó el pago; las siguientes entradas corresponden al personal autorizado. Cada entrada conserva responsable y fecha; `payment_attempts` conserva el resultado financiero ficticio.

## 5. Integridad y aislamiento

### 5.1. Relaciones dentro del mismo negocio

Una FK simple a `product_id` no impide asociar un producto de otro tenant. En los padres `users`, `categories`, `products`, `carts`, `orders` y `demo_cards`, agregar `UNIQUE (tenant_id, id)` para soportar **FK compuestas**, manteniendo `id` como PK.

| Tabla hija | FK compuesta → tabla padre |
| --- | --- |
| `products` | `(tenant_id, category_id)` → `categories(tenant_id, id)` |
| `carts` | `(tenant_id, user_id)` → `users(tenant_id, id)` |
| `cart_items` | `(tenant_id, cart_id)` → `carts`; `(tenant_id, product_id)` → `products` |
| `orders` | `(tenant_id, customer_id)` → `users`; `(tenant_id, cart_id)` → `carts` |
| `order_items` | `(tenant_id, order_id)` → `orders`; `(tenant_id, product_id)` → `products` |
| `payment_attempts` | `(tenant_id, order_id)` → `orders`; `(tenant_id, demo_card_id)` → `demo_cards` |
| `order_status_history` | `(tenant_id, order_id)` → `orders`; `(tenant_id, actor_id)` → `users` |

En las referencias opcionales se admite NULL únicamente en `user_id` o `demo_card_id`, nunca en `tenant_id`. PostgreSQL usa `MATCH SIMPLE` para esas FK.

```sql
ALTER TABLE categories ADD CONSTRAINT categories_tenant_id_id_unique UNIQUE (tenant_id, id);
ALTER TABLE products ADD CONSTRAINT products_category_same_tenant
    FOREIGN KEY (tenant_id, category_id)
    REFERENCES categories (tenant_id, id) ON DELETE RESTRICT;

CREATE UNIQUE INDEX payment_attempts_one_approval
    ON payment_attempts (tenant_id, order_id)
    WHERE outcome = 'approved';
```

Las FK evitan asociaciones cruzadas; **no filtran las lecturas ni autorizan usuarios**. Laravel debe establecer el tenant por el host válido, aplicar el contexto a todas las consultas y verificar identidad y propiedad del recurso. No confiar en `tenant_id` recibido del cliente ni en el contenido de un token sin validarlo. Las relaciones Eloquent pueden usar sus IDs simples dentro de ese contexto; las FK compuestas constituyen una protección adicional en PostgreSQL.

`User`, `Category`, `Product`, `Cart`, `CartItem`, `Order`, `OrderItem`, `DemoCard`,
`PaymentAttempt` y `OrderStatusHistory` utilizan `BelongsToTenant` y `TenantBuilder`:
sus consultas se filtran por el `TenantContext` actual y las escrituras rechazan
pertenencias cruzadas. Los seeders utilizan un
contexto explícito por negocio; el SQL directo no recibe estos filtros automáticamente.

El modelo base no exige RLS ni esquemas por tenant. RLS puede evaluarse como protección adicional con roles y contexto de conexión correctamente configurados; no sustituye autorización ni pruebas de aislamiento.

### 5.2. Restricciones locales y reglas transaccionales

- `CHECK` para precios e importes positivos, cantidades y revisiones positivas, saldo no negativo y valores válidos de roles/estados.
- `CHECK (email = lower(btrim(email)))` junto a la unicidad por tenant.
- En `carts`: `CHECK ((user_id IS NULL) <> (guest_token_hash IS NULL))`.
- En intentos: aprobar exige `demo_card_id IS NOT NULL`.
- En historial: estados permitidos; el estado previo solo es NULL al registrar `preparing`.
- En pedidos: `pending/failed` implica atención NULL; `paid` implica `preparing/on_way/delivered`. Escribir el CHECK con pruebas explícitas de NULL para que un valor desconocido no lo eluda.

La existencia de detalles, su suma, la propiedad del carrito por el cliente, el rol del comprador/actor, los estados anteriores y la coincidencia entre pago y pedido son reglas **entre filas o tablas**. Validarlas en servicios transaccionales; no intentar resolverlas mediante CHECK con consultas a otras tablas. No introducir triggers generales ni un motor de reglas.

### 5.3. Borrado y conservación

Usar `RESTRICT` en las relaciones comerciales y con tenants. Desactivar usuarios, categorías, productos y tarjetas en lugar de borrar registros referenciados. Los pedidos, detalles, intentos e historial no se eliminan desde la aplicación.

La limpieza de un carrito borra sus líneas, no su pedido. Un carrito referenciado por pedidos se conserva. Los datos temporales sin referencias solo se depuran bajo la política de retención de PV-04. Evitar cascadas que puedan eliminar el historial de un negocio completo.

## 6. Índices iniciales

Además de las PK y unicidades ya descritas:

| Tabla | Índice | Uso |
| --- | --- | --- |
| `products` | `(tenant_id, category_id, is_active, is_available)` | Catálogo por categoría y soporte de su FK. |
| `orders` | `(tenant_id, customer_id, created_at DESC, id DESC)` | Historial paginado del cliente. |
| `orders` | `(tenant_id, fulfillment_status, created_at, id)` con filtro `payment_status = 'paid'` | Lista operativa del personal. |
| `cart_items` / `order_items` | `(tenant_id, product_id)` | Referencias a productos; las unicidades existentes cubren carrito/pedido. |
| `payment_attempts` | `(tenant_id, demo_card_id)` | Referencia a la tarjeta; su unicidad cubre el pedido. |
| `order_status_history` | `(tenant_id, order_id, created_at, id)` | Secuencia del pedido. |

Las FK no crean índices automáticamente en las columnas hijas. Revisar cobertura por el prefijo de índices existentes antes de agregar otros. Evitar índices duplicados; confirmar los adicionales con `EXPLAIN ANALYZE` y carga representativa.

## 7. Operaciones críticas

### Confirmar el checkout

1. Validar tenant, cliente activo y propiedad del carrito. Bloquear el carrito en una transacción; todas sus modificaciones deben usar el mismo bloqueo y aumentar `revision`.
2. Resolver primero la clave de checkout: devolver el pedido propio ya creado si la petición coincide, o rechazar su reutilización con otros datos. Comprobar también `(cart_id, revision)` para no crear otra compra de la misma selección. Una repetición no reescribe precios ni detalles del pedido existente.
3. Para una compra nueva, consultar productos y categorías vigentes, comprobar disponibilidad y calcular el total. Si difiere de lo mostrado al cliente, solicitar nueva confirmación antes de crear el pedido. Coordinar estos registros durante la transacción para evitar validar una versión y guardar otra.
4. Insertar pedido y detalles históricos en la misma transacción. El carrito no se vacía todavía.

**Control de selección pendiente:** el cliente puede modificar productos o abrir la edición de los datos de entrega. Abrir una edición incrementa la revisión del carrito. Al confirmar una nueva revisión se marca el pendiente anterior con `superseded_at` y se crea su reemplazo en la misma transacción. Si falla la confirmación, el anterior sigue vigente. Una repetición de la confirmación devuelve el mismo pedido, sin reescribir sus detalles. El simulador rechaza pedidos reemplazados, con una revisión de carrito distinta, vencidos o con tres intentos procesados. La vigencia se calcula como `created_at + 24 horas`, sin columna ni estado adicional.

### Procesar el pago ficticio

1. Validar cliente, tenant y clave del intento. Bloquear el carrito cuando intervenga, el pedido y después la tarjeta, siempre en un orden consistente. Usar transacciones cortas y bloqueos de filas (`FOR UPDATE`).
2. Si la clave ya tiene resultado y la huella coincide, devolverlo; rechazar su reutilización con otros datos. Si existe un cobro aprobado, no volver a descontar. Un reintento deliberado usa otra clave, hasta tres intentos procesados por pedido durante su vigencia de 24 horas. Volver a comprobar disponibilidad y respetar el importe histórico del pedido.
3. Validar el fixture en memoria sin persistir los campos del formulario. Un rechazo crea un intento rechazado y deja el pedido sin atención, con pago `failed`; conserva el carrito y el saldo.
4. Una aprobación descuenta saldo, registra el intento aprobado, cambia el pedido a `paid` con atención `preparing`, inserta el estado inicial y vacía la selección comprada aumentando su revisión. Todo se confirma en **un solo commit**.

El índice de aprobación única complementa los bloqueos, pero por sí solo no protege el saldo de una tarjeta utilizada por pedidos distintos. El carrito no se vacía si falla la transacción. Los errores técnicos no se convierten en aprobaciones ni se registran con payloads sensibles.

### Atender pedidos

Bloquear el pedido antes de comprobar la transición e insertar su historial. Solo se avanza por `preparing → on_way → delivered` y con pago confirmado.

## 8. Implementación en Laravel

| Fase | Tablas o trabajo |
| --- | --- |
| F02 | `tenants`; adaptar `users` con pertenencia, rol y correo único por tenant. Sembrar negocios de prueba. |
| F03 | `users.auth_version`; sesiones por host, autorización, desactivación y cambio de contraseña propia. |
| F04 | `categories`, `products`. |
| F05 | `carts`, `cart_items`, `orders`, `order_items`. |
| F06 | `demo_cards`, `payment_attempts` y entrada inicial de `order_status_history`; restricciones de estados sin reembolsos mediante migración incremental. |
| F07 | Transiciones operativas y seguimiento de pedidos pagados. |

- Crear migraciones incrementales. Para usuarios existentes, asignar su tenant antes de imponer `NOT NULL`; no inventar un negocio por defecto. Eliminar el índice global de correo al establecer su unicidad compuesta.
- Usar modelos singulares convencionales: `Tenant`, `User`, `Category`, `Product`, `Cart`, `CartItem`, `Order`, `OrderItem`, `DemoCard`, `PaymentAttempt`, `OrderStatusHistory`.
- Declarar explícitamente `protected $table = 'order_status_history'` en su modelo, deshabilitar `updated_at` y definir las relaciones de cliente y actor con `User` mediante `customer_id` y `actor_id`.
- Mantener PK simples. Crear FK compuestas con el Schema Builder e índices parciales/CHECK mediante SQL explícito en las migraciones cuando sea necesario.
- Usar `timestampsTz()`, casts de importes a decimal y transacciones con `lockForUpdate()`. Los índices no sustituyen la lógica de negocio.
- `tenant_id`, roles privilegiados, precios aplicados y estados financieros se asignan desde servicios confiables, no mediante asignación masiva de peticiones públicas.
- `personal_access_tokens` (Laravel Sanctum) guarda el hash de cada token de acceso con su cuenta (`tokenable`), el `tenant_id` del negocio (nulo para el superadministrador), la `auth_version` de la cuenta al emitirse, las abilities y el vencimiento. Se consulta antes de conocer el negocio de la solicitud, por eso no usa el filtro por tenant; la cuenta se busca después dentro de su negocio. La tabla `sessions` ya no se usa (la API no tiene sesiones). `password_reset_tokens` se conserva de la migración base, sin uso ni endpoints públicos. No utilizar un broker de recuperación que trate el correo como identidad global.
- La tabla `jobs` de Laravel respalda la cola de trabajos en segundo plano. Hoy solo se usa para generar el comprobante en PDF de un pedido pagado (`GenerateInvoice`). No agregar colas para funcionalidades excluidas (correo, SMS o notificaciones).
- Los recursos de API para despachadores exponen solo los detalles del pedido y la entrega necesarios, sin hashes del simulador; el correo y la cédula de facturación solo llegan al administrador y, en el detalle de un pedido, al despachador, nunca al repartidor. Registrar otras acciones relevantes de cuentas/catálogo en logs estructurados con tenant, actor, fecha y referencia, sin secretos; retención según PV-04.

## 9. Comprobaciones del modelo

- El mismo correo se admite en dos tenants y se rechaza duplicado dentro de uno.
- FK compuestas rechazan productos, clientes, tarjetas o actores de otro negocio; consultas y endpoints impiden lecturas cruzadas.
- Un carrito operativo pertenece a una sola cuenta del negocio y conserva su selección entre sesiones.
- Solicitudes de checkout repetidas o simultáneas no duplican la compra de una selección.
- Los importes del pedido coinciden con sus detalles; no se aceptan cantidades inválidas ni precios manipulados.
- Cambiar el catálogo o desactivar una cuenta no altera el pedido histórico.
- Intentos concurrentes producen un solo cobro aprobado por pedido y nunca saldo negativo.
- Cada transición tiene responsable y fecha; no se atienden pedidos sin pagar ni se alteran pagos desde el flujo operativo.
- Formularios, logs, excepciones, sesiones y respuestas no conservan números completos ni CVV ficticios o reales.

## 10. Referencias

- [Requerimientos del sistema](Requerimientos/REQUIREMENTS.md).
- [Definiciones funcionales y técnicas](DECISIONS.md).
- [Plan de implementación](IMPLEMENTATION_PLAN.md).
- [PostgreSQL: restricciones y claves foráneas](https://www.postgresql.org/docs/16/ddl-constraints.html).
- [PostgreSQL: índices parciales](https://www.postgresql.org/docs/16/indexes-partial.html).
- [PostgreSQL: bloqueos de filas](https://www.postgresql.org/docs/16/explicit-locking.html).
- [Laravel: modelos Eloquent](https://laravel.com/docs/13.x/eloquent).
