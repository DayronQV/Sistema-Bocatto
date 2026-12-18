# Sistema-Bocatto — Definiciones funcionales y técnicas

**Referencias:** `Requerimientos/REQUIREMENTS.md`, `ARCHITECTURE.md` e `IMPLEMENTATION_PLAN.md`.

## 1. Propósito

Definir el alcance y los criterios de diseño de una plataforma multitenant de pedidos de comida rápida. El escenario de demostración comprende dos negocios independientes: BOCATTO y un segundo local con nombre por definir. La plataforma permite incorporar otros negocios mediante el mismo sistema.

## 2. Funcionamiento del sistema

| Área | Definición | Referencia |
| --- | --- | --- |
| Alta de negocios | Datos iniciales del negocio y su administrador definidos en seeders y cargados en una transacción, sin preguntas interactivas. El dueño recibe su acceso y credenciales. No existe registro público de negocios ni panel de superadministrador. | RF-01 |
| Identificación | Cada negocio utiliza un subdominio basado en un slug único. | RF-01, RF-02 |
| Cuentas | Cada cuenta pertenece a un negocio. El correo normalizado es único dentro de ese negocio y puede repetirse en otros. | RF-03, RF-04 |
| Acceso al catálogo | El catálogo y sus imágenes son públicos (solo lectura, solo lo activo, con límite de uso) para que cualquiera vea el menú con la URL del negocio. El visitante puede armar un carrito en su navegador; el carrito del servidor, el checkout, los pagos y los pedidos requieren rol cliente. Al iniciar sesión, el carrito del visitante se pasa al del servidor, que valida cada producto. | RF-04, RF-07, RF-08 |
| Entrada del personal | El personal inicia sesión en el dominio central y continúa en el subdominio de su negocio (`negocio.dominio/admin`). Como `localStorage` no se comparte entre subdominios, el acceso central entrega un código de un solo uso (60 s, un intento, ligado al negocio y a la sesión de origen) que el negocio cambia por un token propio; el token del acceso central se cierra. Si la redirección falla, el personal sigue trabajando en el dominio central. El login de la tienda de cada negocio (`negocio.dominio/login`) es solo para clientes: si entra una cuenta del personal con la contraseña correcta, no se emite token y se le indica el acceso central (con una contraseña incorrecta no se revela que el correo es del personal). Al cerrar sesión, o cuando esta vence, el personal vuelve al login central y no a la tienda del negocio; el cliente vuelve al login de la tienda. | RF-02, RF-04 |
| Roles | Administrador, despachador y cliente. Desde Usuarios, el administrador gestiona solo al personal de su negocio y asigna los roles Administrador o Despachador. No puede desactivarse ni cambiar su propio rol; los clientes se registran por separado. | RF-16, RF-17 |
| Autenticación | Tokens Bearer de Laravel Sanctum (API sin estado, sin sesiones ni cookies, por lo que no hay CSRF), según el diseño del curso («Token JWT/Sanctum»). Cada token guarda el `tenant_id` de la cuenta, vence en 8 horas (30 días con «mantener sesión») y se revoca al cerrar sesión o cambiar rol, correo, estado o contraseña. El token vive en `localStorage`: se acepta el riesgo de XSS mitigando con vencimiento corto y revocación. | RF-04, RNF-01 |
| Rutas de pedidos | La API de pedidos usa nombres en español y recursos REST de Laravel (`apiResource`): cliente `GET/POST /pedidos`, `GET /pedidos/{id}`, `POST /pedidos/{id}/pagos`; despachador y administrador `/despacho/pedidos` con `PUT /despacho/pedidos/{id}/estado` para avanzar el flujo; repartidor `/reparto/pedidos` con `PUT /reparto/pedidos/{id}/estado` para confirmar la entrega. El prefijo por rol evita mezclar permisos en una misma ruta. Las repeticiones son seguras: un pedido ya avanzado responde 409 y un pago repetido no cobra dos veces (restricciones únicas y bloqueos de fila, sin cabecera `Idempotency-Key`). Auth, carrito, catálogo y administración conservan sus rutas actuales. | Caso práctico U3 T4 |
| Contraseñas | Cambio propio con contraseña actual, conservando únicamente el token actual. Sin restablecimiento de contraseñas de otras cuentas, recuperación pública ni correos. | RF-04 |
| Catálogo | Categorías y productos con nombre, descripción, precio, imagen y disponibilidad manual. Las variedades se representan como productos independientes. | RF-05, RF-06, RF-07 |
| Carrito | Varios productos, edición de cantidades, eliminación y total calculado en el servidor. Cada carrito pertenece a un negocio y a una cuenta. El carrito **no se conserva entre sesiones**: al cerrar sesión se vacía, de modo que una selección no comprada no reaparece al volver a entrar más tarde u otro día. No existe carrito anónimo ni elección entre selecciones. | RF-08, RF-10 |
| Entrega | Exclusivamente a domicilio y gratuita. Se solicitan celular, dirección y referencia, sin campo de ciudad. El personal coordina la entrega fuera del sistema. | RF-09, RF-13 |
| Ubicación de entrega | Decidimos incorporar, de forma **opcional**, que el cliente marque en un mapa el punto exacto de su domicilio durante el checkout, como complemento de la dirección escrita. Puede usar su ubicación actual (pidiendo permiso al navegador) o mover el marcador a mano y confirmarlo; si niega el permiso o no desea marcarla, la dirección y la referencia escritas siguen bastando. La ubicación se asocia al pedido y el administrador y el despachador la ven en el detalle. Tomamos esta decisión porque una referencia escrita a veces no alcanza para hallar la casa, y un punto en el mapa le ahorra vueltas al repartidor. Para el mapa se eligió **Leaflet con teselas de OpenStreetMap** junto con la **API de geolocalización del navegador**, por ser una solución gratuita, sin clave de API ni facturación, respetuosa de la privacidad (la posición solo se toma con permiso del usuario) y suficiente para marcar un punto; se prefirió sobre servicios de pago como Google Maps para evitar costos y sobreingeniería. | RF-09, RF-13 |
| Checkout | Pantalla separada con nombres, correo, cédula de 10 dígitos, celular de 10 dígitos que comienza con 09, dirección, referencia y resumen. La cédula se valida por formato, sin consultas oficiales. No se emiten facturas. El formulario de tarjeta ficticia corresponde al simulador de F06. | RF-09, RF-10 |
| Pedido pendiente | El cliente puede abrir su edición. Al confirmar cambios, el pedido anterior queda reemplazado sin alterar sus datos originales y se registra el nuevo pendiente. Solo el pendiente vigente admite pago. Un pedido confirmado pero **no pagado se cancela al cerrar sesión**: únicamente un pago aprobado conserva el pedido (que pasa a la atención). | RF-08, RF-10 |
| Pago | Simulador interno con tarjetas ficticias predefinidas y saldo de prueba. Valida titular, número, vencimiento, CVV ficticio e importe calculado en el servidor. No admite tarjetas reales ni utiliza una pasarela externa. | RF-11, RF-12, RNF-03 |
| Confirmación | Una aprobación habilita el pedido en «En preparación» y muestra el número, resumen y total de la compra en pantalla. El saldo ficticio se descuenta una sola vez. | RF-12 |
| Tarjetas de demostración | Veinte tarjetas compartidas por negocio de demostración, sin asignación a clientes: quince con saldo inicial de USD 200 (suficiente para varias compras) y cinco con USD 0 para probar el rechazo por fondos insuficientes. Titular CLIENTE DE PRUEBA, vencimiento 12/35 y CVV ficticio 123. Repetir el seeder conserva los saldos actuales; solo los negocios de demostración (Fast Food y Burger City) las reciben. | RF-11 |
| Vigencia y reintentos | Cada pendiente vence a las 24 horas desde su creación y admite tres intentos procesados. Repetir una misma clave devuelve su resultado sin consumir otro intento. Un formulario inválido no crea un intento; las solicitudes se limitan además a cinco por minuto y cliente. | RF-10, RF-11, RF-12 |
| Atención | Solo los pedidos pagados ingresan a la atención: una selección confirmada sin pago aún no es un pedido. Tres estados, En preparación → En camino → Entregado, sin estados de «pendiente de pago» ni «rechazado» en este módulo. El administrador y el despachador actualizan el estado; el cliente consulta los propios. Las listas del administrador, el despachador y el repartidor se ordenan por prioridad: primero «En preparación», luego «En camino» y al final «Entregado», y dentro de cada grupo lo más reciente arriba. El despachador ve productos, cantidades, los datos de entrega (dirección y referencia) y los que el cliente dio al pagar (nombre, celular, correo y cédula), solo en el detalle del pedido y no en la lista; el repartidor ve únicamente nombre, celular y datos de entrega, nunca el correo ni la cédula. | RF-13, RF-14 |
| Detalle del pedido | El detalle encabeza con los datos del cliente (nombre, celular y, solo para el administrador, correo) y de entrega (dirección y referencia), seguido de los productos con su categoría como referencia visual. El importe se muestra como «Total pagado» porque el pedido ya está pagado; no se muestran la cédula ni tarjetas de indicadores (KPIs). | RF-13, RF-14 |
| Contexto comercial | Interfaz en español, moneda USD y zona horaria America/Guayaquil. | RN-05, RNF-05 |
| Negocios independientes | BOCATTO y cada local tienen sus propios usuarios, catálogo, carritos, pedidos y pagos. Los locales son tenants, no sucursales de BOCATTO. | RF-01, RF-02, RNF-10 |

## 3. Arquitectura y organización

- Backend Laravel con PHP, Eloquent y PostgreSQL en `backend/`.
- Frontend React con JSX, Tailwind CSS y Vite en `frontend/`.
- Comunicación mediante API REST, HTTP y JSON. React utiliza Fetch para consultar los endpoints.
- Una única aplicación backend concentra la lógica de negocio; la presentación corresponde al frontend.
- Una base PostgreSQL y tablas compartidas, con `tenant_id` en los registros asociados a cada negocio.
- El alta de otro tenant amplía los datos de los seeders y utiliza la misma estructura, sin crear bases, duplicar tablas ni modificar la lógica de la aplicación.
- Middleware para identificar el tenant, autenticación y autorización de las operaciones privadas.
- Consultas restringidas, policies y restricciones de integridad para impedir asociaciones y accesos entre negocios.
- Transacciones y control de concurrencia para evitar pedidos y cobros duplicados.
- Docker Compose para los entornos PHP, Node.js y PostgreSQL. Composer y NPM mantienen sus dependencias y archivos de bloqueo por separado.

## 4. Seguridad y consistencia

- Resolver únicamente subdominios válidos y separar las rutas centrales de las rutas de negocio.
- Rechazar operaciones comerciales sin tenant válido. Establecer y limpiar el contexto en cada solicitud y proceso.
- Obtener `tenant_id` del contexto confiable del servidor; no aceptarlo como un identificador libre del navegador.
- Comprobar identidad, pertenencia, rol y acceso al recurso en cada operación privada.
- Aislar autenticación, cambios de contraseña propia y credenciales por negocio, incluso cuando se repite un correo.
- Registrar los resultados de pagos mediante referencias internas y datos enmascarados. No guardar números completos o CVV en pedidos, pagos, logs, sesiones o respuestas.
- Verificar el aislamiento mediante pruebas de lectura y escritura cruzadas y solicitudes sin contexto.

## 5. Límites funcionales

La plataforma cubre catálogo, carrito, checkout, pago simulado y atención de pedidos en línea. No incluye:

- Inventario, conteo de stock, movimientos de existencias, insumos, recetas ni proveedores.
- Notificaciones automáticas por correo, SMS, push o centro de notificaciones.
- Facturas PDF, electrónicas, fiscales ni documentos de facturación independientes.
- Promociones, cupones, descuentos, reportes ni estadísticas de ventas.
- Ventas presenciales, caja, POS, arqueos, nómina ni contabilidad.
- Cobros reales, pasarelas externas ni panel de administración de tarjetas.
- Cancelaciones de pedidos pagados, devoluciones ni reembolsos de saldo ficticio.
- Retiro en local, cargos de envío, gestión de repartidores, rutas ni seguimiento por GPS en tiempo real. (La ubicación de entrega opcional en el mapa sí se incluye; ver «Ubicación de entrega».)
- Aplicaciones móviles nativas.

Los productos se marcan manualmente como disponibles o no disponibles. La confirmación de compra y el seguimiento se consultan en pantalla. El registro de datos de facturación en el checkout no implica emitir una factura.

## 6. Especificaciones por concretar

| Código | Área | Detalle | Referencia |
| --- | --- | --- | --- |
| PV-04 | Operación | Infraestructura, carga, retención, respaldos y objetivos de recuperación y rendimiento. | RNF-03, RNF-06, RNF-07, RNF-08 |
| PT-01 | Entorno | Configuración local de subdominios, puertos y compatibilidad de dependencias. | F01, F02 |

Estos detalles se especifican antes de implementar el proceso correspondiente. La secuencia y los criterios de cierre se describen en `IMPLEMENTATION_PLAN.md`.

## 7. Decisiones técnicas de mantenimiento

Resultado de la auditoría general del proyecto; se dejan explícitas para no tener que descubrirlas leyendo el código.

- **Estilos.** La interfaz usa CSS escrito a mano, por pantallas (`frontend/src/styles/*.css`). Tailwind CSS está instalado solo por su reinicio de estilos y unas pocas clases utilitarias; no se usa como sistema de diseño. Los estilos nuevos siguen la convención del CSS a mano.
- **Idioma de las rutas.** Las rutas de operación del negocio están en español (`/pedidos`, `/despacho/pedidos`, `/tarjetas-pago`); las de administración y autenticación, en inglés (`/users`, `/admin/products`, `/auth/login`). Se conservan así porque el frontend ya las consume; las rutas nuevas siguen el criterio del módulo al que pertenecen.
- **Proxies de confianza.** En producción `TRUSTED_PROXIES=cloudflare` confía solo en los rangos publicados por Cloudflare. Con `*` cualquiera podría falsificar `X-Forwarded-For` y evadir los límites de uso por IP. El firewall del VPS debe abrir 80/443 únicamente a esos rangos.
- **Pruebas.** Las pruebas multitenant corren en PostgreSQL, en un esquema temporal con TODAS las migraciones reales (`TenantTestCase`), y el flujo de CI (`.github/workflows/ci.yml`) ejecuta ambas suites.
- **Tablas sin uso.** `sessions` y `password_reset_tokens` (de la migración base de Laravel) no se usan: la API autentica con tokens y no hay recuperación de contraseña. Se mantienen para no editar una migración ya aplicada en producción.
- **Tres archivos de Compose.** `compose.yaml` es el despliegue endurecido que levanta todo con `docker compose up -d --build` en una máquina limpia (imagen multi-etapa, usuario `appuser`, solo nginx publica un puerto, PostgreSQL y Redis en una red interna, cola en Redis, datos en volúmenes). `compose.dev.yaml` es el entorno de desarrollo con bind mounts y recarga en caliente, y `docker-compose.prod.yml` es el del VPS (HTTPS con Cloudflare). Compose toma `compose.yaml` por defecto, por eso el de desarrollo se invoca con `-f compose.dev.yaml`.
- **Arranque sin pasos manuales.** En el despliegue endurecido el servicio `app` genera `APP_KEY` si falta (la guarda en el volumen de `storage` para que el worker y el planificador usen la misma), aplica las migraciones y siembra solo si la base está vacía (`php artisan bocatto:setup`). `DEMO_DATA=true` permite cargar los negocios de demostración fuera de local.
- **Ruta única de estado.** `PUT /api/pedidos/{id}/estado` delega según el rol en la lógica de `/despacho/pedidos/{id}/estado` (administrador y despachador) y `/reparto/pedidos/{id}/estado` (repartidor asignado). Las rutas por rol se conservan porque el frontend las usa.
