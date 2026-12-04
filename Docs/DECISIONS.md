# BOCATTO — Registro de decisiones del proyecto

**Versión:** 1.0  
**Documento de referencia:** `REQUIREMENTS.md`, versión 3.0  
**Referencia técnica:** práctica de clases `unidad3-saas-demo.zip`

## 1. Propósito

Registrar las decisiones de negocio y técnicas que orientarán BOCATTO, evitando ampliar su alcance o asumir aspectos no validados. Este archivo complementa los requerimientos y la arquitectura; no los reemplaza.

**Estados:** Aprobada (acordada en la conversación), Propuesta técnica (forma de implementación sugerida a partir de la práctica), Pendiente (requiere validación antes de implementar el proceso afectado).

## 2. Decisiones de negocio aprobadas

| ID | Decisión | Justificación / alcance | Referencia |
| --- | --- | --- | --- |
| DEC-01 | Autorregistro de negocios desde el dominio central y creación de su administrador inicial. No habrá panel de superadministrador. | Seguir la práctica de clases y reducir complejidad. | RF-01 |
| DEC-02 | Cada negocio se identifica por un subdominio con slug único. | Cada establecimiento dispone de una tienda independiente dentro de la misma plataforma. | RF-01, RF-02 |
| DEC-03 | Cuentas independientes por negocio; un cliente debe registrarse en cada negocio donde desee comprar. El correo puede repetirse entre negocios, no dentro de uno. | Mantener identidades e historiales separados. | RF-03, RF-04 |
| DEC-04 | Catálogo público sin inicio de sesión; cuenta obligatoria antes de finalizar la compra. | Facilitar la exploración y proteger las compras y su historial. | RF-04, RF-07, RF-08 |
| DEC-05 | Tres roles: administrador, trabajador y cliente. El administrador crea y administra cuentas de trabajadores de su negocio. | No se requieren roles independientes para cajeros, cocineros o repartidores. | RF-16, RF-17 |
| DEC-06 | Catálogo organizado por categorías; cada producto tiene su precio y disponibilidad manual. Las variedades se manejan como productos independientes. No habrá promociones ni descuentos. | Evitar inventario, recetas, variantes avanzadas y reglas comerciales complejas. | RF-05, RF-06, RF-07 |
| DEC-07 | El carrito permite agregar varios productos, revisar cantidades y total, retirar productos y continuar al checkout. Un único negocio por carrito y pedido. | Simplificar el flujo y evitar compras cruzadas entre tenants. | RF-08, RF-10 |
| DEC-08 | Entrega exclusivamente a domicilio y sin costo adicional. Se solicita celular, ciudad, dirección y referencia durante el checkout. | Mantener la atención sencilla, sin mapas, geolocalización, rutas, repartidores ni retiro en local. El personal del negocio realiza o coordina la entrega fuera del sistema. | RF-09, RF-13 |
| DEC-09 | Checkout separado del carrito, antes de procesar el pago. Incluye nombres y apellidos o razón social, correo electrónico, tipo y número de documento, datos de entrega, formulario de tarjeta ficticia y resumen del pedido. | Reproducir la experiencia de compra de la referencia visual aportada. Los campos fiscales se registran en el pedido, sin emitir una factura. Los tipos de documento y sus validaciones exactas quedan pendientes. | RF-09, RF-10, PV-01 |
| DEC-10 | Pago simulado propio mediante tarjetas ficticias predefinidas, sin pasarela externa ni dinero real en la primera versión. El formulario solicita titular, número, vencimiento y CVV de prueba. | Permitir demostrar validaciones y descuento de saldo ficticio, con aprobación o rechazo. Los datos de prueba se provisionan como fixtures; no se requiere un panel de tarjetas ni un módulo bancario. Se prohíbe utilizar tarjetas reales. | RF-11, RF-12, RNF-03 |
| DEC-11 | Mostrar «Compra exitosa» o «Pago exitoso» en pantalla con el resumen y número del pedido cuando el simulador aprueba la compra. No se emitirán facturas electrónicas, fiscales ni documentos de facturación independientes. | Brindar una confirmación clara sin ampliar el alcance tributario del prototipo. | RF-12 |
| DEC-12 | Estados de atención: Recibido → En preparación → En camino → Entregado. El administrador y trabajador actualizan estados; el cliente consulta los propios. | Seguimiento sencillo, sin GPS ni actualización en tiempo real obligatoria. Los estados de pago se gestionan por separado. | RF-13, RF-14 |
| DEC-13 | El administrador puede cancelar pedidos pagados que no hayan sido entregados y devolver el saldo ficticio cuando corresponda. | Resolver excepciones sin un módulo de devoluciones. Conservar motivo, historial y referencia; aplicar la devolución una sola vez. Las condiciones exactas quedan pendientes. | RF-12, RF-13, PV-02 |
| DEC-14 | Exclusivamente ventas y pedidos en línea. No habrá ventas presenciales, reportes, estadísticas de ventas, caja, POS, arqueos ni cuadres de caja. | BOCATTO es una tienda virtual y gestor de pedidos, no un sistema integral de administración de restaurantes. Los registros operativos de pedidos y pagos sí se conservan. | Sección 3, RF-10 a RF-14 |
| DEC-15 | Interfaz en español, moneda USD y zona horaria comercial America/Guayaquil. | Contexto del proyecto y consistencia de importes y fechas. El envío es gratuito; no se introduce un motor tributario. | RN-05, RNF-05 |



- Resolver solo subdominios válidos del dominio configurado; separar claramente las rutas centrales y las rutas de negocio. No permitir consultas privadas sin contexto de tenant. El scope de la práctica no filtra cuando falta ese contexto; no debe copiarse ese comportamiento en recursos comerciales.
- Comprobar la pertenencia y el rol en toda operación privada, incluidas las solicitudes de Livewire. Establecer y limpiar correctamente el contexto en cada solicitud o proceso que lo utilice. El `tenant_id` no debe aceptarse libremente desde formularios.
- Usar unicidad por tenant y correo normalizado. Ajustar registro, autenticación, recuperación, límites de intentos y sesiones para evitar que dos cuentas con el mismo correo interfieran. El autorregistro de negocio y el de cliente son flujos diferentes.
- Proteger las relaciones entre registros del mismo tenant mediante restricciones y validaciones de servidor. Crear el negocio y su administrador inicial de forma transaccional.
- Validar el pago y los importes en el servidor. Usar datos ficticios de demostración, referencias internas y operaciones atómicas e idempotentes para cobros y devoluciones. No almacenar números completos o CVV de tarjetas en registros comerciales, ni admitir datos bancarios reales.

La revisión del ZIP es estática; no se ejecutaron los contenedores, las pruebas ni una auditoría de seguridad. Estas adaptaciones deben comprobarse durante el desarrollo.

## 4. Decisiones pendientes

| ID | Tema | Pendiente de resolver | Referencia |
| --- | --- | --- | --- |
| PV-01 | Checkout y entrega | Tipos de documento y validaciones exactas, ciudades o cobertura. No se añadirá un cargo de entrega. | RF-09, RF-10 |
| PV-02 | Cancelaciones | Estado límite, motivos y tratamiento de excepciones de devolución. | RF-12, RF-13 |
| PV-03 | Simulador | Fixtures de tarjetas ficticias, saldos, ámbito de saldo, vigencia, reintentos y expiración de pedidos pendientes. | RF-11, RF-12 |
| PV-04 | Operación | Infraestructura, carga esperada, retención, respaldo y metas de recuperación y rendimiento. Se mantiene el respaldo diario como propuesta inicial. | RNF-03, RNF-06, RNF-07, RNF-08 |
| PT-01 | Versiones y configuración | Confirmar compatibilidad de versiones y dependencias, configuración local de subdominios, cookies y puertos al inicializar el proyecto. | DT-01, DT-03, DT-07 |

**Fuera del alcance actual:** seleccionar e integrar una pasarela Sandbox o de producción. Podrá evaluarse después, con revisión de seguridad, recepción de fondos y obligaciones aplicables. No es un bloqueo para desarrollar el simulador interno.

## 5. Control de cambios

- Las decisiones aprobadas deben reflejarse en `REQUIREMENTS.md` y `ARCHITECTURE.md`.
- Las decisiones propuestas o pendientes no autorizan funcionalidades adicionales; deben resolverse antes de implementar la parte afectada.
- No reintroducir promociones, reportes, caja, facturación electrónica ni pagos reales sin una aprobación expresa y actualización del alcance.
- Mantener este documento conciso. El modelo de datos se detallará en `DATABASE.md` y la secuencia de desarrollo en `IMPLEMENTATION_PLAN.md`.

### Historial

| Versión | Cambio |
| --- | --- |
| 1.0 | Registro inicial de las decisiones acordadas: cuentas por negocio, autorregistro y subdominios, catálogo público, exclusión de promociones, entrega gratuita, checkout con datos de facturación y entrega, simulador de tarjetas, confirmación y seguimiento de pedidos. |
