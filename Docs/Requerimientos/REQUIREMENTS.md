# Sistema-Bocatto — Especificación de requerimientos de software

**Tipo de sistema:** Aplicación web multitenant de pedidos y ventas en línea de comida rápida  
**Estado:** Especificación funcional; detalles por concretar en la sección 8
**Documento relacionado:** `DECISIONS.md`

## 1. Introducción

El proyecto Sistema-Bocatto desarrollará una plataforma web compartida para negocios de comida rápida, como hamburgueserías, pizzerías y locales de salchipapas. El escenario inicial contempla dos negocios independientes: uno llamado BOCATTO y un segundo local cuyo nombre está pendiente de definir. BOCATTO es el nombre de uno de los negocios, no la denominación de toda la plataforma ni de una cadena de sucursales.

Cada negocio será un tenant con su propio subdominio, administrador, despachadores, catálogo, clientes y pedidos. Cada cliente tendrá una cuenta propia en el negocio donde compra. La información privada de ambos negocios permanecerá separada. El repositorio conserva el nombre Sistema-Bocatto; el escenario inicial de dos negocios no limita la incorporación posterior de otros negocios prevista en RNF-10.

El cliente podrá explorar el catálogo, agregar productos al carrito, revisar su compra y acceder a una pantalla de finalización de compra (checkout). Allí proporcionará datos de facturación y entrega e ingresará una tarjeta ficticia para realizar un pago simulado. Tras una aprobación, podrá consultar el pedido y su estado. El administrador gestionará el catálogo y las cuentas de despachadores; el personal autorizado atenderá los pedidos pagados hasta su entrega a domicilio.

## 2. Objetivo

Facilitar la compra en línea de comida rápida y la atención de pedidos de cada negocio mediante una plataforma sencilla, segura y mantenible, que reproduzca un flujo de comercio electrónico completo sin efectuar cobros reales y garantice el aislamiento multitenant.

## 3. Alcance

### 3.1. Incluido

- Operación inicial con dos negocios independientes: BOCATTO y un segundo local con nombre por definir, cada uno tratado como un tenant.
- Alta inicial de negocios y administradores mediante seeders con datos definidos en código, e identificación por subdominio.
- Cuentas independientes por negocio, autenticación, cambio de contraseña propia y permisos por rol.
- Administración de categorías, productos, precios, imágenes y disponibilidad manual.
- Catálogo con sesión, carrito de compras y checkout para clientes autenticados.
- Registro de datos de facturación y entrega a domicilio gratuita.
- Pago simulado con tarjetas ficticias y confirmación de compra en pantalla.
- Gestión de cuentas de despachadores, atención de pedidos y seguimiento por estados.

### 3.2. Excluido

Promociones, cupones y descuentos; ventas presenciales, POS, caja, arqueos y cuadres de caja; reportes y estadísticas de ventas; inventario cuantitativo, insumos, recetas y proveedores; nómina y contabilidad; facturación electrónica o fiscal; cobros reales y pasarelas externas en esta versión; retiro en local; cargos de envío; gestión de repartidores, rutas y GPS; aplicaciones móviles nativas y personalización avanzada de alimentos.

Se excluyen expresamente el control de existencias y movimientos de inventario, las notificaciones automáticas (correo, SMS, push o centro de notificaciones) y la generación de facturas PDF. La disponibilidad de productos se marcará manualmente como disponible o no disponible; las cantidades del carrito y del pedido no constituyen un control de stock. La confirmación de compra y el seguimiento se consultarán en pantalla, sin envío de avisos.

Los pedidos y pagos se conservarán para la operación y su historial. No se implementarán cancelaciones de pedidos pagados, devoluciones ni reembolsos de saldo ficticio. No se requiere un módulo separado de ventas, facturación, reportes o administración de tarjetas.

## 4. Actores

| Actor | Responsabilidades |
| --- | --- |
| Visitante | Acceder al registro de clientes o al inicio de sesión; no consultar catálogo, imágenes ni carrito. |
| Cliente | Comprar en su negocio, gestionar su carrito, completar el checkout, pagar con tarjeta ficticia y consultar sus pedidos. |
| Administrador del negocio | Acceder con la cuenta entregada por el proveedor y administrar las categorías, productos, cuentas de despachadores y pedidos de su tenant. |
| Despachador | Consultar los pedidos pagados de su negocio, sus productos y datos de entrega necesarios, y actualizar los estados de atención. |
| Proveedor de la plataforma | Definir en los seeders los datos iniciales del negocio y su administrador, ejecutar la carga y entregar al dueño su dirección de acceso y credenciales. Es un operador técnico, no un rol de cuenta de negocio. |

El visitante no es un rol de cuenta. Los tres roles autenticados son administrador, despachador y cliente. El simulador de pagos es un componente interno, no un usuario ni un proveedor externo. No se contempla un panel de superadministrador.

## 5. Requerimientos funcionales (RF)

### 5.1. Gestión multitenant

#### RF-01. Alta de negocios por el proveedor e identificación

El proveedor de la plataforma deberá definir en seeders el nombre comercial y slug de cada negocio y los datos de su administrador inicial. Al ejecutar la carga, el sistema deberá crear el tenant y su cuenta administrativa asociada sin solicitar datos mediante preguntas en la terminal. Cada negocio tendrá un identificador único y un subdominio basado en su slug. El proveedor entregará al dueño la dirección de acceso y sus credenciales por un canal externo al sistema. La carga será transaccional: si falla una operación, no deberá quedar un registro incompleto. Ejecutarla nuevamente no deberá duplicar negocios o cuentas ni restablecer contraseñas existentes. No habrá formulario ni endpoint público para registrar negocios; el registro público de clientes se realiza dentro de cada negocio conforme a RF-03.

**Criterio de aceptación:** el proveedor puede dar de alta BOCATTO y el segundo local con administradores y subdominios independientes. El navegador no permite crear negocios mediante una ruta pública; cada administrador utiliza las credenciales entregadas para acceder exclusivamente a su negocio.

#### RF-02. Separación de información y acceso por negocio

El sistema deberá identificar el tenant correspondiente a cada solicitud y asociar a él las cuentas, categorías, productos, carritos, pedidos, pagos y datos de facturación y entrega. Las operaciones privadas deberán comprobar la pertenencia al negocio y los permisos del usuario. El dominio central no habilitará operaciones privadas de los tenants.

**Criterio de aceptación:** modificar un subdominio, URL o identificador no permite consultar ni modificar información privada de otro negocio; una solicitud comercial sin tenant válido se rechaza.

### 5.2. Gestión de usuarios

#### RF-03. Registro de clientes por negocio

El sistema deberá permitir crear cuentas de clientes en el negocio correspondiente mediante nombre, correo electrónico y contraseña. El correo podrá repetirse en negocios diferentes, pero será único dentro de cada negocio. El registro público asignará exclusivamente el rol cliente.

**Criterio de aceptación:** el mismo correo puede registrarse en dos negocios con credenciales e historiales independientes; un registro duplicado dentro del mismo negocio se rechaza.

#### RF-04. Autenticación y contraseñas

El sistema deberá permitir que clientes, administradores y despachadores inicien y cierren sesión en su negocio. Una persona autenticada podrá cambiar su contraseña confirmando la actual. Se exigirá autenticación antes de finalizar una compra y para acceder a funciones privadas. Las cuentas desactivadas no podrán operar.

No habrá restablecimiento de contraseñas de otras cuentas, formulario público de recuperación ni envío de correos. El cambio de contraseña propia exige conocer la actual y conserva únicamente la sesión en la que se realiza.

Desde el desplegable del perfil se accede a **Mi cuenta** y **Cerrar sesión**. Cada persona autenticada puede editar su propio nombre y correo. Cambiar el correo requiere confirmar la contraseña actual, conserva la sesión actual e invalida las demás. El correo normalizado debe ser único dentro del negocio. La pantalla muestra los datos personales editables y el cambio de contraseña, sin mostrar el negocio ni el estado de la cuenta como campos del perfil.

Al iniciar sesión normalmente, el cliente accede al catálogo, que ocupa la primera opción de su menú lateral. Si inició sesión para continuar una compra o consultar un pedido, vuelve a ese destino permitido. El administrador accede a un panel con el área de contenido en blanco hasta seleccionar una opción. Mi cuenta se abre únicamente al elegirla desde el perfil.

**Criterio de aceptación:** las credenciales de un tenant no permiten acceder ni cambiar la contraseña de una cuenta de otro tenant, incluso si ambas tienen el mismo correo. Una cuenta desactivada no conserva acceso mediante sesiones anteriores. Cambiar la contraseña propia invalida las demás sesiones.

#### RF-16. Administración de usuarios del personal

Desde **Usuarios**, el administrador podrá crear, consultar, modificar, activar y desactivar cuentas de administradores y despachadores de su negocio, asignando uno de esos dos roles definidos. Las credenciales iniciales deberán establecerse mediante un procedimiento seguro. Los clientes se registran por separado y no se administran desde esta opción. El despachador no podrá concederse privilegios de administrador.

**Criterio de aceptación:** una cuenta creada accede únicamente a las funciones del rol asignado. Cambiar su rol, correo o estado revoca los accesos anteriores sin perder su historial. Un administrador no puede cambiar su propio rol ni desactivarse desde Usuarios; edita sus datos personales desde Mi cuenta. Las operaciones concurrentes no pueden dejar al negocio sin un administrador activo.

#### RF-17. Control de acceso por roles

El administrador podrá gestionar el catálogo, las cuentas de administradores y despachadores y los pedidos de su negocio. El despachador solo podrá consultar y atender pedidos pagados, sin modificar productos, precios, usuarios ni resultados de pago. El cliente solo podrá comprar y acceder a sus propios datos y pedidos.

**Criterio de aceptación:** el servidor rechaza solicitudes directas a funciones que el rol o el tenant no autoricen.

### 5.3. Gestión y consulta del catálogo

#### RF-05. Administración de categorías

El administrador deberá poder crear, consultar, modificar y retirar de uso categorías de su catálogo, preservando la consistencia de los productos relacionados y de los pedidos históricos.

**Criterio de aceptación:** las categorías solo organizan productos de su negocio; retirar una categoría no altera los pedidos anteriores ni permite comprar productos retirados de la oferta.

#### RF-06. Administración de productos

El administrador deberá poder crear, consultar, modificar y desactivar productos de su negocio, indicando nombre, descripción, categoría, precio, imagen cuando corresponda y disponibilidad. El control de disponibilidad será manual. Los precios serán positivos; los cambios no alterarán pedidos anteriores.

**Criterio de aceptación:** actualizar un producto modifica el catálogo actual; los productos no disponibles no pueden comprarse y el historial mantiene sus datos originales.

#### RF-07. Consulta del catálogo con sesión

El sistema deberá mostrar el catálogo del negocio correspondiente exigiendo una cuenta activa y una sesión del mismo negocio. Los productos estarán organizados por categorías y mostrarán nombre, descripción, precio e imagen cuando exista. El sistema impedirá seleccionar productos no disponibles.

**Criterio de aceptación:** sin sesión, la interfaz abre el login y la API rechaza el acceso a productos, categorías e imágenes con 401. Con una cuenta activa, se consulta únicamente el catálogo de su negocio y solo se seleccionan productos disponibles.

### 5.4. Carrito y finalización de compra

#### RF-08. Carrito de compras

El cliente autenticado podrá agregar varios productos, acceder a su carrito, modificar cantidades positivas, retirar productos, seguir comprando y consultar subtotal y total. Cada cuenta tendrá un único carrito por negocio, conservado al cerrar y volver a iniciar sesión. El catálogo, el carrito y el checkout requieren una cuenta activa.

Antes de confirmar el pedido, el servidor volverá a verificar precios y disponibilidad; informará cualquier cambio y requerirá una nueva confirmación. El envío será gratuito.

La selección pertenece siempre a la cuenta autenticada; no existe carrito de visitante ni elección entre selecciones. Puede modificar un pedido pendiente: al confirmar los cambios se registra su reemplazo y el anterior conserva sus datos históricos.

**Criterio de aceptación:** el cliente agrega varios productos, revisa el carrito, modifica cantidades, inicia sesión si es necesario y conserva la selección del negocio; el total se recalcula y no se aceptan productos ajenos, agotados o cantidades inválidas.

#### RF-09. Checkout: datos de facturación y entrega

Al continuar al pago desde el carrito, el sistema deberá mostrar una pantalla de checkout con las siguientes secciones y el resumen de la compra:

| Sección | Campos |
| --- | --- |
| Datos del cliente | Nombres y apellidos, correo electrónico y cédula de 10 dígitos. |
| Datos de entrega | Celular de 10 dígitos que comienza con 09, dirección y referencia del domicilio. No se solicita ciudad. |
| Pago simulado | Nombre del titular ficticio, número de tarjeta de prueba, fecha de vencimiento y código de seguridad ficticio (CVV). |
| Resumen | Productos, cantidades, subtotal, envío de USD 0,00 y total definitivo. |

Los datos de facturación y entrega se validarán y asociarán al pedido antes de procesar el pago. La dirección será de entrega, sin exigir una segunda dirección de facturación. Los datos de tarjeta se tratarán exclusivamente en el simulador, conforme a RNF-03. No se emitirá factura electrónica ni fiscal. Para las demostraciones académicas deberán utilizarse identidades y tarjetas de prueba.

**Criterio de aceptación:** no se puede procesar un pago sin los datos obligatorios; el usuario puede revisar el total y corregir los datos antes de presionar «Pagar ahora».

#### RF-10. Registro y confirmación del pedido

El sistema deberá permitir al cliente autenticado confirmar la compra desde el checkout. El pedido deberá registrar un identificador único, negocio, cliente, fecha, productos, cantidades, precios aplicados, total y datos de facturación y entrega. Inicialmente quedará pendiente de pago. Los datos históricos no cambiarán si el catálogo se modifica posteriormente.

La cédula se valida por formato de 10 dígitos, sin consultas a registros oficiales. El cliente podrá consultar sus pedidos y abrir la edición del pendiente. Una confirmación corregida conserva el pedido anterior como reemplazado; no sobrescribe sus productos, importes ni datos personales. Solo el pedido pendiente vigente podrá procesarse en el simulador.

**Criterio de aceptación:** confirmar una compra válida genera un único pedido con su información completa y total calculado en el servidor. Repetir la misma solicitud no genera otro pedido.

### 5.5. Pagos simulados

#### RF-11. Procesamiento del pago simulado con tarjeta

El sistema deberá proporcionar un simulador interno de pagos, sin conexión bancaria ni dinero real, con tarjetas de prueba previamente definidas y saldos ficticios. Deberá validar el número ficticio, titular, vencimiento, código de seguridad de prueba y saldo suficiente, según el total calculado en el servidor. Solo se admitirán tarjetas expresamente habilitadas para pruebas; no se aceptarán tarjetas reales ni números arbitrarios. Las tarjetas de prueba se proporcionarán mediante datos iniciales de demostración, sin un módulo de gestión de tarjetas para usuarios.

Para la demostración, BOCATTO dispone de diez tarjetas compartidas entre sus clientes: cinco con saldo inicial de USD 100 y cinco con USD 0, sin tarjetas por cliente ni carga automática para otros negocios. Todas usan titular CLIENTE DE PRUEBA, vencimiento 12/35 y CVV ficticio 123. Los saldos gastados no se reponen al repetir la carga inicial.

Cada pedido admite tres intentos procesados durante las 24 horas siguientes a su creación. Las solicitudes repetidas con la misma clave y datos no consumen otro intento. Los formularios inválidos se rechazan antes de procesar un pago. Un rechazo permite otro intento mientras no se haya alcanzado el límite ni vencido el pedido; se limitan además las solicitudes a cinco por minuto y cliente.

**Criterio de aceptación:** una tarjeta de prueba válida con saldo suficiente permite aprobar una operación; una tarjeta desconocida, vencida, con código incorrecto o saldo insuficiente produce un rechazo comprensible sin descontar saldo ni habilitar el pedido. Se rechazan el cuarto intento, los pedidos vencidos, reemplazados o cuya selección cambió sin una nueva confirmación.

#### RF-12. Verificación, registro y resultado de la compra

El sistema deberá verificar y registrar el resultado del simulador en el servidor, con referencia, pedido, tenant, importe, fecha y estado. La aprobación deberá descontar el saldo ficticio una sola vez y habilitar el pedido como Recibido. La confirmación, el descuento y la actualización del pedido deberán mantenerse consistentes aun ante solicitudes simultáneas o repetidas.

Tras una aprobación, se mostrará una pantalla de «Compra exitosa» o «Pago exitoso» con número de pedido, resumen, total y estado inicial, y acceso al seguimiento. El carrito se vaciará solo cuando se confirme la compra. Si falla el pago, se informará al cliente y podrá volver a intentar el pago del mismo pedido, sin generar un segundo cobro aprobado. No se emitirán facturas ni documentos fiscales.

**Criterio de aceptación:** un pago válido produce una única aprobación y un único descuento del saldo ficticio; un rechazo no habilita la atención. Refrescar la confirmación o repetir la solicitud no duplica pedidos ni cobros.

### 5.6. Atención y seguimiento de pedidos

#### RF-13. Gestión de pedidos por negocio

El administrador y el despachador deberán poder consultar los pedidos pagados de su negocio, su detalle de productos, cantidades y datos necesarios para la entrega, y actualizar el estado conforme al flujo de la sección 9. El despachador no tendrá acceso a datos fiscales que no necesite ni podrá modificar el pago. Los cambios de estado deberán registrar fecha, usuario y pedido.

**Criterio de aceptación:** el personal autorizado puede avanzar un pedido pagado hasta su entrega; las transiciones inválidas, los pedidos ajenos y los pedidos sin pago confirmado se rechazan.

#### RF-14. Consulta y seguimiento de pedidos del cliente

El cliente deberá poder consultar el historial de sus propios pedidos dentro del negocio, incluyendo número, fecha, productos, total, estado de pago y estado de atención. El estado actualizado deberá reflejarse al consultar nuevamente el pedido. No se requiere rastreo GPS ni tiempo real.

**Criterio de aceptación:** al actualizar un despachador el estado de un pedido, su cliente puede consultarlo; otros clientes o tenants no pueden acceder a él.

## 6. Requerimientos no funcionales (RNF)

Las condiciones de seguridad son obligatorias desde el inicio. Las metas de rendimiento y recuperación son propuestas de validación, no resultados comprobados.

| Código | Requerimiento | Descripción y criterio de verificación |
| --- | --- | --- |
| RNF-01 | Seguridad de acceso | Almacenar contraseñas mediante hash seguro, proteger sesiones y cookies, usar HTTPS en producción, limitar intentos de autenticación y recuperación, y comprobar permisos en el servidor. Verificar cierre de sesión, accesos sin permiso y bloqueo de cuentas desactivadas. |
| RNF-02 | Aislamiento multitenant | Restringir consultas, autenticación, recuperación de contraseña, archivos privados, carritos y operaciones al tenant válido. No confiar en identificadores enviados por el navegador. Probar lectura y escritura cruzada, sesiones y correos iguales en al menos dos negocios, incluyendo solicitudes sin contexto de tenant. |
| RNF-03 | Privacidad y seguridad de pagos | Recopilar solo información necesaria; restringir datos personales, fiscales y de entrega según el rol. Aceptar exclusivamente tarjetas ficticias identificadas como pruebas. No almacenar ni registrar números completos, CVV o credenciales bancarias reales; evitar guardar el número completo o CVV de prueba en pedidos, pagos, registros técnicos o sesiones. Los datos de validación de fixtures de prueba deberán mantenerse protegidos; registrar solo referencias y datos enmascarados cuando se necesiten. Verificar que entradas sensibles no se filtren a logs ni respuestas. |
| RNF-04 | Integridad y consistencia | Validar cantidades, precios, importes y asociaciones en el servidor; usar precisión decimal, restricciones de integridad y transacciones para operaciones críticas. Evitar pedidos y descuentos de saldo duplicados, incluso ante concurrencia. Verificar con solicitudes repetidas, simultáneas y fallos parciales. |
| RNF-05 | Usabilidad y accesibilidad básica | Interfaces en español, navegación clara, botones identificables, formularios etiquetados, mensajes comprensibles y diseño adaptable a móviles y computadoras. Verificar los flujos de compra y atención con teclado y pantallas de ambos tipos. |
| RNF-06 | Rendimiento | Como meta inicial, el percentil 95 del tiempo de respuesta del servidor será de hasta 2 segundos en operaciones habituales de catálogo, carrito y consultas de pedidos, bajo una carga de prueba acordada. Validar mediante pruebas de carga con datos representativos. |
| RNF-07 | Respaldo y recuperación | Realizar respaldos periódicos protegidos de los datos y archivos necesarios. Se propone un respaldo diario y una prueba de restauración antes del despliegue. Acordar retención y objetivos de recuperación (PV-04). |
| RNF-08 | Compatibilidad | Los flujos principales deberán funcionar en navegadores modernos de escritorio y móvil, sin instalaciones adicionales. Verificar en versiones estables acordadas de Chrome, Firefox, Edge y Safari. |
| RNF-09 | Mantenibilidad | Organizar el código por responsabilidades y documentar instalación, configuración y despliegue. Mantener pruebas automatizadas de autenticación, aislamiento, carrito, pagos y estados. Verificar que una instalación pueda reproducirse con la documentación. |
| RNF-10 | Capacidad de crecimiento | Permitir incorporar negocios ampliando sus datos iniciales en seeders, sin desplegar otra aplicación, duplicar tablas ni modificar la lógica de negocio. Verificar el alta de un negocio adicional sin afectar los existentes. |
| RNF-11 | Seguridad de entradas y aplicación | Validar entradas y archivos en el servidor, proteger contra CSRF, XSS e inyección SQL, limitar formatos y tamaños de imágenes y mantener secretos fuera del repositorio. Probar archivos inválidos, solicitudes manipuladas y acceso a rutas no autorizadas. |
| RNF-12 | Trazabilidad y verificación de pagos | Registrar acciones relevantes de usuarios, cambios de estado y resultados de pago con tenant, fecha, responsable o referencia interna, sin datos sensibles. El navegador no podrá decidir que un pago fue aprobado. Verificar rechazo de resultados manipulados y consistencia del historial. |

## 7. Reglas de negocio

| Código | Regla |
| --- | --- |
| RN-01 | Todas las compras se realizan en línea por clientes autenticados. |
| RN-02 | Cada cuenta pertenece a un negocio; el correo es único dentro de ese negocio. |
| RN-03 | Cada carrito, pedido y pago corresponde a un único negocio. |
| RN-04 | Solo se compran productos activos, disponibles y pertenecientes al negocio actual. |
| RN-05 | El servidor calcula y conserva los precios e importes originales del pedido; la moneda es USD y el envío es gratuito. |
| RN-06 | Solo una aprobación válida del simulador habilita el pedido para atención. No se efectúan cobros reales. |
| RN-07 | El estado del pago y el estado de atención son independientes. El personal no puede marcar un pago como aprobado manualmente. |
| RN-08 | Los datos obligatorios de facturación y entrega se registran antes de procesar el pago. |
| RN-09 | Cada pedido puede tener como máximo un cobro simulado aprobado; los reintentos no deben duplicar operaciones. |
| RN-10 | El administrador gestiona solo su negocio; el despachador atiende pedidos pagados sin administrar usuarios, catálogo ni pagos. |
| RN-11 | El cliente solo consulta sus propios pedidos del negocio donde está autenticado. |
| RN-12 | Los pedidos pagados siguen el flujo de atención hasta la entrega, sin cancelación ni devolución de saldo. El historial se conserva. |

## 8. Especificaciones por concretar

Los siguientes detalles se especifican antes de implementar los procesos correspondientes, dentro del alcance funcional.

| Código | Tema | Pendiente | Relación |
| --- | --- | --- | --- |
| PV-04 | Operación | Validar carga esperada, infraestructura, retención de datos, respaldos y objetivos de recuperación. | RNF-03, RNF-06, RNF-07, RNF-08 |

La integración con proveedores de pagos reales o Sandbox está fuera del alcance.

## 9. Flujo general y estados

1. La persona accede al subdominio de un negocio, crea una cuenta o inicia sesión y consulta su catálogo.
2. Agrega productos y continúa navegando; cuando termina, abre el carrito.
3. Revisa productos, cantidades y total con su cuenta de cliente activa, y continúa al checkout.
4. En el checkout completa los datos de facturación y entrega, revisa el resumen e ingresa los datos de una tarjeta ficticia.
5. Presiona «Pagar ahora»; el servidor valida la compra, registra el pedido pendiente y procesa el pago simulado.
6. Si se aprueba, se descuenta el saldo ficticio y se muestra la confirmación de compra exitosa; el pedido queda Recibido. Si falla, se informa el resultado y se conserva la posibilidad de reintento sin cobro duplicado.
7. El despachador o administrador consulta el pedido pagado y actualiza su estado hasta la entrega.
8. El cliente consulta el estado y el historial de sus pedidos.

### 9.1. Estados de atención

| Estado | Significado | Transición normal |
| --- | --- | --- |
| En preparación | Pago simulado aprobado; el negocio prepara los alimentos. | En camino |
| En camino | El pedido salió hacia su destino. | Entregado |
| Entregado | El pedido llegó al cliente. | Ninguna |

El flujo de atención es `En preparación → En camino → Entregado`. Un pedido existe para la atención únicamente cuando el pago simulado fue aprobado: al aprobarse, inicia directamente en «En preparación». Una selección sin pagar no se registra como pedido y no entra en el flujo operativo.

### 9.2. Estados del pago

| Estado | Significado |
| --- | --- |
| Pendiente | No existe aprobación del simulador. |
| Pagado | El simulador confirmó el cobro ficticio. |
| Fallido | El intento fue rechazado; puede reintentarse según la política definida. |

Los estados de pago no pueden modificarse mediante los controles de atención del pedido.

## 10. Criterios generales de aceptación

- Registrar BOCATTO y el segundo local como negocios independientes por subdominio y verificar aislamiento de cuentas, catálogo y operaciones.
- Registrar el mismo correo en dos negocios y demostrar autenticación y cambios de contraseña propia independientes.
- Administrar categorías, productos y cuentas de despachadores con permisos correctos.
- Explorar el catálogo, agregar varios productos, revisar el carrito y completar el checkout con los datos de facturación y entrega.
- Probar pagos ficticios aprobados y rechazados, saldo insuficiente, vencimiento, duplicados y concurrencia; verificar confirmación de compra y ausencia de cobros reales.
- Atender un pedido desde Recibido hasta Entregado y consultar su estado con la cuenta del cliente propietario.
- Verificar los RNF, especialmente seguridad, aislamiento, privacidad e integridad.
- Completar todo el flujo sin módulos de caja, reportes, promociones, inventario, notificaciones automáticas ni generación de facturas, incluidas las PDF. La disponibilidad será manual y la confirmación y el seguimiento se consultarán en pantalla.

## 11. Resumen del alcance

| Tipo | Cantidad |
| --- | ---: |
| Requerimientos funcionales vigentes | 16 |
| Requerimientos no funcionales | 12 |
| Reglas de negocio | 12 |
| Especificaciones de negocio por concretar | 1 |

El sistema comprende catálogo, carrito, checkout, pago simulado y atención de pedidos, con seguridad y aislamiento multitenant como condiciones transversales. La disponibilidad de productos es manual; la confirmación y el seguimiento se consultan en pantalla. RF-04 permite cambiar la contraseña propia confirmando la actual; no incluye recuperación ni restablecimiento de otras cuentas.
