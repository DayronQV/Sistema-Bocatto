# Sistema-Bocatto — Plan de implementación por fases

**Referencias:** `Requerimientos/REQUIREMENTS.md`, `DECISIONS.md` y `ARCHITECTURE.md`.

## 1. Objetivo y alcance

Desarrollar la plataforma del proyecto Sistema-Bocatto de manera incremental, siguiendo las convenciones de Laravel y la arquitectura multitenant del sistema. El escenario inicial tendrá dos negocios de comida rápida independientes: BOCATTO y un segundo local con nombre por definir. Cada uno tendrá su propio tenant; no se tratarán como sucursales de BOCATTO. Cada fase deberá producir un resultado verificable antes de continuar con la siguiente.

Se utilizará Laravel y PHP en `backend/`, React con JSX en `frontend/`, PostgreSQL, Eloquent, Tailwind CSS, Node.js, NPM, Vite, Composer, Docker Compose y Git/GitHub. React consumirá una API REST de Laravel mediante HTTP y JSON. El backend será una única aplicación, con subdominios por negocio y base de datos compartida con `tenant_id`; no se divide en microservicios. La autenticación utiliza sesiones por host y se implementa en F03, después de establecer el contexto multitenant.

El flujo objetivo es: registro o inicio de sesión → catálogo → carrito → checkout → pago simulado → confirmación de compra → atención y seguimiento del pedido.

No se implementarán promociones, descuentos, reportes, caja, POS, ventas presenciales, facturación electrónica, costos de envío, retiro en local, pasarelas externas, cobros reales, inventario cuantitativo ni gestión de repartidores o GPS.

El alcance excluye notificaciones automáticas, generación de facturas PDF, cancelaciones de pedidos pagados y devoluciones de saldo ficticio. No agregar control de stock ni jobs o colas para avisos o documentos excluidos. Los productos tendrán disponibilidad manual; la compra y el seguimiento se confirmarán mediante pantallas consultadas por el usuario.

## 2. Secuencia de implementación

| Fase | Nombre | Dependencia | Requerimientos principales |
| --- | --- | --- | --- |
| F01 | Preparación, arquitectura y entorno | Ninguna | RNF-09, RNF-11; habilitante para todos los RF |
| F02 | Base multitenant y carga inicial de negocios | F01 | RF-01, RF-02 |
| F03 | Autenticación, roles y usuarios del personal | F02 | RF-03, RF-04, RF-16, RF-17 |
| F04 | Administración y catálogo con sesión | F03 | RF-05, RF-06, RF-07 |
| F05 | Carrito, checkout y registro del pedido | F04 | RF-08, RF-09, RF-10 |
| F06 | Pagos simulados y confirmación | F05 | RF-11, RF-12 |
| F07 | Atención y seguimiento de pedidos | F06 | RF-13, RF-14 |
| F08 | Validación integral y entrega | F01–F07 | Todos los RF y RNF vigentes |

Las pruebas y la seguridad se incorporarán en cada fase, no únicamente en F08. Los detalles por concretar se especifican antes de las tareas que dependen de ellos. La secuencia no representa fechas ni duraciones comprometidas.

## 3. Detalle de las fases

### F01 — Preparación, arquitectura y entorno

**Objetivo:** disponer de un proyecto reproducible y una base técnica coherente con los requerimientos y la arquitectura.

**Actividades:**
- Revisar `REQUIREMENTS.md` y `DECISIONS.md`; actualizar `ARCHITECTURE.md` y preparar `DATABASE.md` con las entidades, relaciones, restricciones y estados necesarios. Resolver los detalles de cada parte antes de sus migraciones; no diseñar módulos excluidos.
- Verificar compatibilidad de PHP, Laravel, React, Tailwind, Node.js y Vite; fijar versiones y archivos de bloqueo. Resolver PT-01, incluyendo subdominios locales, puertos, sesiones y cookies.
- Organizar Laravel en `backend/` y React en `frontend/` y configurar Docker Compose con aplicación PHP, PostgreSQL y herramientas frontend. Configurar `.env.example` sin secretos y conexión a la base de datos de desarrollo y pruebas.
- Configurar React, Tailwind y Vite como frontend independiente, con una página inicial que consulte un endpoint público de estado de la API. Registrar `backend/routes/api.php`, utilizar respuestas JSON y preparar el proxy `/api` de Vite. No generar login, registro, recuperación ni perfil en F01; la autenticación corresponde a F03.
- Inicializar Git, configurar pruebas PHPUnit y formato con Pint si se confirma su compatibilidad. Preparar `AGENTS.md` y las instrucciones básicas de instalación.

**Criterio de cierre:** el entorno se inicia siguiendo la documentación, Laravel conecta con PostgreSQL, React consulta correctamente la API REST, se compilan los recursos, se ejecuta una prueba básica y no hay secretos versionados. La configuración técnica necesaria para F02 está documentada.

### F02 — Base multitenant y carga inicial de negocios

**Objetivo:** permitir que diferentes negocios operen desde subdominios independientes sin compartir sus datos privados.

**Actividades:**
- Implementar las migraciones base de tenants y usuarios necesarias para el alta administrativa, con slug único y pertenencia al negocio. Aplicar unicidad de correo por tenant desde el inicio.
- Utilizar una base PostgreSQL y tablas compartidas con `tenant_id`. El alta de negocios no creará bases ni tablas por tenant. Los dos negocios iniciales no serán un límite fijo del sistema.
- Separar las rutas públicas de estado de las rutas de negocio. Definir los negocios y sus administradores iniciales en seeders, y cargarlos en una transacción sin preguntas interactivas. Conservar las cuentas y contraseñas existentes al repetir la carga. No exponer un endpoint ni un formulario público de alta de negocios.
- Implementar la resolución del tenant mediante middleware y organizar su contexto y consultas restringidas según la arquitectura. Resolver y validar el host y limpiar el contexto al finalizar cada solicitud o proceso; no permitir operaciones comerciales sin un tenant válido.
- Establecer filtros y restricciones de integridad por tenant; derivar `tenant_id` del contexto confiable y no de campos libres del navegador. Incorporar el contexto también a las solicitudes de la API REST.
- Preparar datos de demostración para los dos negocios independientes: BOCATTO y el segundo local con nombre por definir. Utilizar cuentas ficticias y comprobar el aislamiento inicial entre ambos tenants. No abrir funciones privadas hasta completar los controles de F03.
- Verificar el alta de un negocio adicional ampliando los datos de los seeders, sin modificar la lógica de la aplicación ni crear otra base de datos, conservando el aislamiento de los existentes.

**Criterio de cierre:** el proveedor puede dar de alta BOCATTO y el segundo local como negocios independientes, con administradores iniciales y subdominios distintos; un alta incompleta se revierte y no existe registro público de negocios. Un tenant desconocido o una solicitud comercial al dominio central se rechaza. Las consultas de prueba no mezclan datos de negocios.

**RNF prioritarios:** RNF-01, RNF-02, RNF-04, RNF-10, RNF-11.

### F03 — Autenticación, roles y usuarios del personal

**Objetivo:** establecer identidades independientes y permisos de administrador, despachador y cliente.

**Actividades:**
- Implementar el registro de clientes, inicio y cierre de sesión mediante endpoints de la API REST y formularios React, respetando el tenant actual. El registro público asigna solo el rol cliente. Permitir el mismo correo en negocios diferentes, nunca duplicado dentro del mismo negocio.
- Implementar únicamente cambio de contraseña propia con confirmación de la actual. No incluir restablecimiento de contraseñas de otras cuentas, recuperación pública ni notificaciones automáticas.
- Permitir editar el nombre y correo propios desde **Mi cuenta**, accesible en el desplegable del perfil junto con **Cerrar sesión**. Confirmar la contraseña actual al cambiar el correo, comprobar su unicidad por tenant y revocar las demás sesiones. Actualizar el nombre visible al guardar; no mostrar negocio ni estado de cuenta entre los campos personales.
- Autenticar la API mediante sesiones de Laravel y cookies HttpOnly, SameSite=Lax y limitadas al host. React y `/api` comparten origen mediante el proxy o servidor web. Proteger escrituras con CSRF, limitar intentos, almacenar contraseñas como hash y rechazar cuentas desactivadas. La opción de mantener sesión utiliza una cookie recordatoria de 30 días. No almacenar credenciales de acceso en localStorage ni habilitar CORS para otros orígenes.
- Invalidar sesiones anteriores al cambiar el estado de una cuenta; al cambiar la propia contraseña, conservar únicamente la sesión actual. Mantener credenciales y sesiones independientes por tenant.
- Implementar autorización de servidor por tenant y rol mediante middleware y policies, incluidas solicitudes de la API REST y acceso directo a recursos. Definir las rutas y páginas React básicas de cada rol.
- Implementar Usuarios para crear, consultar, editar, activar y desactivar administradores y despachadores del negocio, asignando uno de esos dos roles. Excluir las cuentas de clientes de este módulo. Impedir cambiar el propio rol o desactivar la propia cuenta; ordenar las modificaciones concurrentes y verificar de nuevo los permisos del actor antes de guardar. Revocar sesiones al cambiar rol, correo o estado.

**Criterio de cierre:** un mismo correo funciona con credenciales independientes en dos negocios. No existen accesos cruzados ni escalamiento de roles no autorizado. El administrador gestiona cuentas de administradores y despachadores desde Usuarios; los despachadores no administran catálogo, usuarios ni pagos. Los cambios de rol, correo o estado invalidan los accesos anteriores y el negocio conserva un administrador activo. Cambiar la contraseña propia conserva únicamente la sesión actual. Los formularios React permiten verificar estos flujos.

**RNF prioritarios:** RNF-01, RNF-02, RNF-03, RNF-09, RNF-11, RNF-12.

### F04 — Administración y catálogo con sesión

**Objetivo:** ofrecer un catálogo de comida rápida administrado por cada negocio y accesible con una cuenta activa.

**Actividades:**
- Crear las migraciones y relaciones Eloquent de categorías y productos con pertenencia al tenant, precios positivos y restricciones de integridad.
- Implementar la administración de categorías y productos: nombre, descripción, precio, categoría, imagen y disponibilidad manual. Retirar productos o categorías de uso sin afectar los datos históricos.
- Validar archivos de imagen, formatos, tamaños y acceso a recursos; impedir asociaciones entre categorías y productos de distintos tenants.
- Construir las interfaces administrativas y el catálogo con sesión con React, Tailwind y solicitudes a la API. Organizar productos por categorías y mostrar sus datos vigentes; impedir selección de productos no disponibles.
- Preparar datos ficticios de comida rápida para BOCATTO y el segundo local, manteniendo separados sus catálogos.

**Criterio de cierre:** el administrador gestiona exclusivamente su catálogo; solo una cuenta activa puede consultar el catálogo, sin seleccionar productos agotados o ajenos. El despachador no puede modificar productos. Las imágenes inválidas y los precios no válidos se rechazan.

**RNF prioritarios:** RNF-02, RNF-04, RNF-05, RNF-06, RNF-08, RNF-11.

### F05 — Carrito, checkout y registro del pedido

**Objetivo:** completar la selección de productos y registrar una compra pendiente de pago con sus datos históricos.

**Datos del checkout:** nombres, correo, cédula de 10 dígitos, celular de 10 dígitos que comienza con 09, dirección y referencia. No se solicita ciudad ni se consultan registros oficiales.

**Actividades:**
- Implementar carrito por negocio, con selección de varios productos, edición de cantidades, eliminación, subtotal y total. Permitir seguir comprando y acceder a una pantalla de carrito independiente.
- Catálogo público; carrito del servidor solo con sesión de cliente (el visitante arma uno local que se pasa al iniciar sesión; ver Docs/DECISIONS.md, «Acceso al catálogo»). Conservar un único carrito por cuenta y negocio. Impedir el acceso a carritos ajenos.
- Crear la pantalla de checkout con los datos del cliente y entrega definidos para esta fase, además del resumen del pedido. El envío cuesta USD 0,00; no emitir facturas. El formulario de tarjeta de prueba se completa e integra en F06.
- Crear las migraciones y modelos de pedidos, detalles y datos asociados conforme a `DATABASE.md`. Validar precios, cantidades, disponibilidad y pertenencia al negocio en el servidor; si cambian precios o disponibilidad, solicitar una nueva confirmación.
- Registrar el pedido pendiente de pago, con precios y datos históricos. Aplicar transacciones y mecanismos de idempotencia para no duplicar pedidos; no habilitar atención ni declarar pagos aprobados en esta fase.
- Permitir consultar los pedidos propios y modificar el pendiente. Una nueva confirmación reemplaza el anterior conservando su historial, sin duplicar un pedido por solicitudes repetidas.

**Criterio de cierre:** un cliente inicia sesión, agrega varios productos y completa los datos obligatorios; al salir y volver recupera su carrito. El servidor calcula el total correcto y crea un solo pedido pendiente; no acepta datos inválidos, productos ajenos o precios manipulados. Los cambios posteriores en el catálogo no modifican el pedido registrado.

**RNF prioritarios:** RNF-01 a RNF-05, RNF-06, RNF-11.

### F06 — Pagos simulados y confirmación de compra

**Objetivo:** reproducir un pago en línea con tarjetas ficticias y saldos simulados, sin dinero real ni proveedor externo.

**Reglas del simulador:** diez tarjetas exclusivas de BOCATTO, compartidas entre sus clientes; cinco con USD 100 iniciales y cinco con USD 0. Los pendientes vencen a las 24 horas y admiten tres intentos procesados. Las repeticiones idempotentes no consumen intentos ni saldo adicional. Los formularios inválidos no cuentan como intento de pago.

**Actividades:**
- Implementar un simulador interno separado de vistas y controladores, con datos de prueba predefinidos y protegidos. No crear un panel de administración de tarjetas ni conectar una pasarela bancaria.
- Completar el checkout con titular ficticio, número de tarjeta de prueba, vencimiento y CVV ficticio. Identificar el formulario claramente como simulación; aceptar solo tarjetas habilitadas para pruebas, nunca datos reales. Excluir los campos sensibles de logs, sesiones, errores y registros de pedidos/pagos.
- Implementar validación de tarjeta y saldo, cálculo de importe en servidor y registro de intentos y resultado con referencia interna, tenant, importe, fecha y estado.
- Aplicar transacciones y control de concurrencia (por ejemplo, bloqueo de saldo y restricciones de unicidad según el diseño) para garantizar un único descuento y aprobación por pedido. No confiar en el navegador para aprobar pagos.
- Ante aprobación, marcar el pago como Pagado y el pedido en preparación, vaciar el carrito y mostrar «Compra exitosa» con número, resumen, total y acceso al seguimiento. Ante rechazo, informar el resultado y permitir reintentar el mismo pedido según la política acordada.

**Criterio de cierre:** una tarjeta ficticia válida produce un único cobro simulado; tarjetas desconocidas, vencidas, con CVV incorrecto o saldo insuficiente se rechazan sin descuento. Repetir o enviar solicitudes simultáneas no duplica pedidos ni cobros ni permite un saldo inconsistente. Refrescar la confirmación no vuelve a cobrar. Ningún dato sensible se registra o expone.

**RNF prioritarios:** RNF-02, RNF-03, RNF-04, RNF-05, RNF-11, RNF-12.

### F07 — Atención y seguimiento de pedidos

**Objetivo:** completar el ciclo operativo del pedido y permitir al cliente consultar su progreso.

**Actividades:**
- Implementar la lista operativa y detalle de pedidos pagados del administrador y despachador de cada negocio. Mostrar al despachador productos, cantidades, datos de entrega y los datos que el cliente dio al pagar solo en el detalle; el repartidor no recibe correo ni cédula.
- Implementar transiciones de atención: En preparación → En camino → Entregado (el pedido inicia en preparación al aprobarse el pago). Registrar fecha, usuario y pedido de cada cambio, y mantener separados los estados de pago y atención.
- Implementar historial y detalle de pedidos propios del cliente, mostrando estado de pago y atención actualizado al volver a consultar. No requerir GPS ni tiempo real.

**Criterio de cierre:** un pedido pagado avanza hasta Entregado y el cliente propietario puede ver cada cambio. Se rechazan transiciones inválidas, accesos cruzados, preparación sin pago y modificaciones de pago por personal operativo.

**RNF prioritarios:** RNF-01, RNF-02, RNF-03, RNF-04, RNF-05, RNF-12.

### F08 — Validación integral y entrega

**Objetivo:** comprobar la primera versión completa y preparar una entrega académica reproducible.

**Previo:** cerrar PV-04 (carga, infraestructura, retención, respaldo y recuperación) para acordar las pruebas y metas definitivas.

**Actividades:**
- Ejecutar pruebas unitarias, funcionales e integración con PostgreSQL, cubriendo todos los criterios de aceptación de `REQUIREMENTS.md`.
- Probar el flujo completo con BOCATTO y el segundo local como tenants independientes, el mismo correo en ambos, administradores, despachadores y clientes; incorporar un tercer negocio de prueba mediante sus datos iniciales, sin modificar la lógica de la aplicación.
- Verificar autenticación, cambio de contraseña propia, autorización, aislamiento sin contexto y por solicitudes manipuladas a la API REST, validación de entradas, CSRF, XSS, inyección SQL, privacidad, imágenes, secretos y seguridad de sesiones. Comprobar que el simulador no admite datos bancarios reales.
- Probar concurrencia, reintentos, fallos parciales, cambios de precios y estados inválidos; comprobar integridad y trazabilidad.
- Validar experiencia de compra en español, navegación con teclado, diseño adaptable y navegadores acordados. Realizar pruebas de rendimiento con carga representativa (meta propuesta: p95 de hasta 2 segundos para operaciones habituales del servidor) y registrar resultados.
- Configurar respaldos protegidos y ensayar restauración (frecuencia diaria propuesta); revisar la configuración de despliegue, HTTPS si corresponde y ausencia de secretos en el repositorio.
- Actualizar README, arquitectura, mapa real del código y checklist; preparar datos ficticios para la demostración y documentar incidencias o limitaciones. No habilitar cobros reales.

**Criterio de cierre:** los RF vigentes cumplen sus criterios, los RNF se verifican contra las metas acordadas y no quedan fallos de seguridad o aislamiento bloqueantes. Se demuestra el flujo completo desde el registro de un negocio hasta la entrega de un pedido, además del rechazo de pagos de prueba. La instalación y las pruebas son reproducibles y las limitaciones quedan documentadas.

## 4. Seguridad y trazabilidad transversal

| Requerimientos | Incorporación principal | Verificación final |
| --- | --- | --- |
| RNF-01 Seguridad de acceso | F02–F03, protección de funciones nuevas en F04–F07 | F08 |
| RNF-02 Aislamiento multitenant | F02–F07, pruebas cruzadas desde F02 | F08 |
| RNF-03 Privacidad y seguridad de pagos | F03, F05–F07 | F08 |
| RNF-04 Integridad y consistencia | F02–F07 | F08 |
| RNF-05 Usabilidad y accesibilidad | F03–F07 | F08 |
| RNF-06 Rendimiento | F04–F07, consultas e índices según necesidad | F08 |
| RNF-07 Respaldo y recuperación | F01 planificación; F08 ejecución y restauración | F08 |
| RNF-08 Compatibilidad | F01, F03–F07 | F08 |
| RNF-09 Mantenibilidad | F01–F08 | F08 |
| RNF-10 Capacidad de crecimiento | F02 y F03; prueba de alta adicional | F08 |
| RNF-11 Seguridad de entradas y aplicación | F01–F08 | F08 |
| RNF-12 Trazabilidad y verificación de pagos | F03, F06–F07 | F08 |

No se considerará completa una fase si sus pruebas de aislamiento o seguridad aplicables fallan. Las reglas RN-01 a RN-12 de `REQUIREMENTS.md` se aplicarán en las fases que implementen las operaciones correspondientes.

## 5. Especificaciones previas por fase

| ID | Resolver antes de | Tema |
| --- | --- | --- |
| PT-01 | F01 / antes de F02 | Versiones compatibles, subdominios locales, cookies y puertos. |
| PT-02 | F03 | Sesiones Laravel con cookies por host, CSRF y mismo origen; cambio de contraseña propia confirmando la actual, sin recuperación, restablecimiento de otras cuentas ni notificaciones. |
| PV-04 | F01 para planificación; antes de F08 para aceptación | Infraestructura, carga, retención, respaldo y recuperación; concretar antes los requisitos que afecten la recopilación de datos. |

El simulador de pagos es interno y utiliza datos ficticios. Las especificaciones de cada fase deben ser coherentes con los requerimientos y la arquitectura.

## 6. Forma de trabajo y seguimiento

1. Seleccionar una sola fase o tarea del `CHECKLIST.md` y consultar los RF/RNF asociados, las definiciones del sistema y los archivos relevantes.
2. Implementar cambios pequeños siguiendo MVC y las convenciones de Laravel, utilizando servicios solo cuando la lógica lo justifique. Diseñar las páginas React y los contratos JSON de la API junto con la funcionalidad de cada fase.
3. Ejecutar pruebas de la tarea y las regresiones relacionadas; comprobar sus criterios de cierre. No marcar como completado algo que no se verificó.
4. Actualizar `CHECKLIST.md` con resultados y pendientes; actualizar `PROJECT_MAP.md` cuando cambie la estructura real del código y mantener la documentación alineada con la implementación.
5. Guardar los cambios en Git con commits descriptivos por tarea o conjunto coherente de cambios. Continuar a la siguiente fase cuando la anterior esté validada o los bloqueos estén claramente delimitados.

El checklist será la fuente de seguimiento diario; este plan define secuencia y criterios, no duplica el estado de cada tarea. `AGENTS.md` orientará a los agentes para que lean solo la documentación y los archivos necesarios. No se deben inventar archivos o módulos que aún no existan.

## 7. Resultado esperado

Una única aplicación Laravel multitenant, con compras para clientes autenticados y áreas de administración y atención por rol, que permita completar y verificar el flujo de compra y atención por separado en BOCATTO y en el segundo local, sin pagos reales, promociones, reportes ni funcionalidades ajenas al alcance. El escenario inicial de dos negocios conserva la capacidad de incorporar otros. El cierre de cada fase exige comprobar sus criterios y registrar los resultados de las pruebas.
