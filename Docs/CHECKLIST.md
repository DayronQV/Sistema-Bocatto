# Seguimiento de implementación

## F01 — Preparación y entorno

- [x] Requerimientos, definiciones, arquitectura y plan disponibles.
- [x] Modelo de datos documentado en DATABASE.md, con puntos por concretar por fase.
- [x] Backend Laravel y frontend React organizados por separado.
- [x] Entorno Docker con PHP, PostgreSQL y Node.js.
- [x] Conexión de Laravel con PostgreSQL comprobada en la verificación final.
- [x] Comunicación básica React–API comprobada en la verificación final.
- [x] Pruebas básicas ejecutadas después de configurar.
- [x] Compilación del frontend verificada después de configurar.
- [x] Configuración local y plantilla .env.example actualizadas.
- [x] Configuración comercial disponible.
- [x] Configuración de dominios locales comprobada.
- [x] README con configuración local e instrucciones de instalación.
- [x] Formato PHP y exclusión de archivos sensibles comprobados.
- [x] Archivos del proyecto revisados y guardados en Git.

## F02 — Base multitenant

- [x] Implementar tenants y pertenencia de usuarios.
- [x] Implementar resolución del tenant.
- [x] Implementar aislamiento y pruebas con PostgreSQL, incluidos accesos cruzados, ausencia de contexto y un tercer negocio.
- [x] Implementar carga inicial de negocios y administradores mediante seeders, sin preguntas interactivas.

## F03 — Autenticación y permisos

- [x] Sesiones por negocio, cookies por host y protección CSRF.
- [x] Login, logout, registro exclusivo de clientes, cambio propio de contraseña y permisos por rol.
- [x] Sin recuperación pública ni restablecimiento de contraseñas de otras cuentas.
- [x] Usuarios del personal: crear, consultar, editar, activar y desactivar administradores y despachadores; asignar rol y revocar accesos anteriores. Proteger la cuenta del administrador conectado.
- [x] Login React basado en la referencia de BOCATTO, con recurso gráfico exclusivo y diseño adaptable.
- [x] Pruebas PostgreSQL de autenticación, permisos, sesiones e intentos cruzados; compilación y flujos principales revisados en navegador.

## F04 — Administración y catálogo con sesión

- [x] Categorías y productos con aislamiento por tenant, relaciones y restricciones PostgreSQL.
- [x] Administración de categorías, productos, disponibilidad manual y desactivación sin borrado.
- [x] Imágenes PNG/JPG/WEBP validadas, carpetas por negocio y lectura mediante API autorizada.
- [x] Catálogo con sesión React con búsqueda, categorías, filtros de precio, orden y detalle.
- [x] Menús ficticios separados: ocho productos de BOCATTO y cuatro del segundo negocio.
- [x] Suite PostgreSQL completa: 144 pruebas y 548 comprobaciones; compilación React correcta.
- [x] Revisión de escritorio en navegador: catálogo, filtro de categorías, detalle, login y formulario de producto.
- [x] Carga y edición multipart verificadas contra el servidor local con una imagen de 2,6 MB y CSRF.
- [x] Revisión móvil y tableta en anchos de 320, 390 y 768 píxeles: navegación, catálogo, detalle, listado, categorías y formulario de producto.
- [x] Selección de PNG, vista previa, guardado, reemplazo y retirada de imagen comprobados desde el navegador, reabriendo el producto después de guardar.
- [x] Menú lateral cerrado excluido de la navegación accesible y formulario de categorías adaptado al ancho móvil.

## F05 — Carrito, checkout y registro del pedido

- [x] Carrito exclusivo por cuenta de cliente y tenant, con cantidades, eliminación, totales y pantalla independiente.
- [x] Selección persistente entre sesiones, sin carrito anónimo ni diálogo de elección.
- [x] Checkout exclusivo del cliente activo: nombres, correo, cédula, celular, dirección y referencia, sin ciudad.
- [x] Totales en centavos, validación de disponibilidad, revisión y huella del carrito antes de confirmar.
- [x] Pedidos y detalles históricos, transacciones y confirmaciones idempotentes; sin cobros ni preparación.
- [x] Historial propio y edición del pendiente con reemplazo y conservación del anterior.
- [x] Migraciones aplicadas en PostgreSQL local y formato PHP comprobado.
- [x] Suite PostgreSQL completa: 164 pruebas y 723 comprobaciones; compilación React correcta.
- [x] Flujo de cliente: registro o login obligatorio, catálogo, carrito persistente, checkout, pedido, modificación e historial.
- [x] Elección de carritos comprobada en navegador; cierre de sesión sin exposición de la selección privada.
- [x] Diseño revisado en escritorio, móvil de 320/390 píxeles y tableta de 768 píxeles, sin desbordamiento horizontal.
- [x] Datos ficticios de la prueba manual retirados sin modificar cuentas iniciales ni catálogo.

## F06 — Pagos simulados y confirmación

- [x] Diez tarjetas ficticias exclusivas de BOCATTO: cinco con USD 100 iniciales y cinco con USD 0; sin tarjetas por cliente ni reposición automática.
- [x] Formulario de pago con titular, número, vencimiento y CVV ficticios; ayuda para practicar y confirmación en pantalla.
- [x] Validación del servidor: saldo, titular, CVV, vigencia, disponibilidad y propiedad del pedido.
- [x] Pendientes con vigencia de 24 horas y máximo de tres intentos procesados; repeticiones idempotentes no consumen intentos.
- [x] Cobro único, estado Pagado y En preparación, historial inicial y vaciado del carrito en una transacción.
- [x] Rechazo sin descuento ni atención; fallos técnicos revierten todas las operaciones.
- [x] Referencias enmascaradas y credenciales excluidas de respuestas, registros comerciales, logs y datos conservados en sesión.
- [x] Pruebas de dos procesos simultáneos sobre el mismo pedido y sobre la misma tarjeta, con PostgreSQL aislado.
- [x] Migraciones y seeder ejecutados; formato PHP y compilación React correctos.
- [x] Suite completa: 186 pruebas y 952 comprobaciones correctas.
- [x] Navegador: rechazo sin saldo, reintento aprobado, confirmación al recargar, carrito vacío y bloqueo de segundo cobro; vistas de escritorio, móvil y tableta.
- [x] Cuenta y compra ficticias de la revisión retiradas; las diez tarjetas quedan con sus saldos iniciales.

## F07 — Atención y seguimiento de pedidos

- [x] Pantalla de pedidos para administrador y despachador: tarjetas de resumen, búsqueda, filtro por estado, tabla paginada y detalle.
- [x] Transiciones En preparación → En camino → Entregado, un paso a la vez y validadas en el servidor.
- [x] Cada cambio registra responsable y fecha en `order_status_history`; el historial es de solo inserción.
- [x] El despachador ve el correo y la cédula solo en el detalle del pedido; el repartidor nunca los recibe.
- [x] Pedidos pendientes o reemplazados quedan fuera de la atención; el pago no se modifica desde este módulo.
- [x] El cliente consulta su estado de atención e historial actualizados al volver a abrir el pedido.
- [x] Aislamiento por negocio y rol: clientes, otros tenants e invitados no acceden a la atención.
- [x] Límite de 60 solicitudes por minuto y cliente para los cambios de estado.
- [x] Suite PostgreSQL completa: 224 pruebas correctas; compilación React correcta.
- [x] Navegador: lista, detalle, avance de estado, historial con responsable y datos de facturación solo en el detalle para el despachador.

## F08 — Validación y entrega

- [ ] F08: validación integral y entrega.
