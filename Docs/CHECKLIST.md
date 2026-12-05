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
- [x] Restablecimiento exclusivo por el administrador para trabajadores y clientes de su negocio, sin recuperación pública.
- [x] Crear, consultar, editar, activar y desactivar trabajadores; revocar accesos anteriores.
- [x] Login React basado en la referencia de BOCATTO, con recurso gráfico exclusivo y diseño adaptable.
- [x] Pruebas PostgreSQL de autenticación, permisos, sesiones e intentos cruzados; compilación y flujos principales revisados en navegador.

## F04 — Administración y catálogo público

- [x] Categorías y productos con aislamiento por tenant, relaciones y restricciones PostgreSQL.
- [x] Administración de categorías, productos, disponibilidad manual y desactivación sin borrado.
- [x] Imágenes PNG/JPG/WEBP validadas, carpetas por negocio y lectura mediante API autorizada.
- [x] Catálogo público React con búsqueda, categorías, filtros de precio, orden y detalle.
- [x] Menús ficticios separados: ocho productos de BOCATTO y cuatro del segundo negocio.
- [x] Suite PostgreSQL completa: 144 pruebas y 548 comprobaciones; compilación React correcta.
- [x] Revisión de escritorio en navegador: catálogo, filtro de categorías, detalle, login y formulario de producto.
- [x] Carga y edición multipart verificadas contra el servidor local con una imagen de 2,6 MB y CSRF.
- [x] Revisión móvil y tableta en anchos de 320, 390 y 768 píxeles: navegación, catálogo, detalle, listado, categorías y formulario de producto.
- [x] Selección de PNG, vista previa, guardado, reemplazo y retirada de imagen comprobados desde el navegador, reabriendo el producto después de guardar.
- [x] Menú lateral cerrado excluido de la navegación accesible y formulario de categorías adaptado al ancho móvil.

## F05 — Carrito, checkout y registro del pedido

- [x] Carrito de visitante y cliente por tenant, con cantidades, eliminación, totales y pantalla independiente.
- [x] Selección conservada al autenticar; diálogo para elegir cuando la cuenta y el visitante tienen productos.
- [x] Checkout exclusivo del cliente activo: nombres, correo, cédula, celular, dirección y referencia, sin ciudad.
- [x] Totales en centavos, validación de disponibilidad, revisión y huella del carrito antes de confirmar.
- [x] Pedidos y detalles históricos, transacciones y confirmaciones idempotentes; sin cobros ni preparación.
- [x] Historial propio y edición del pendiente con reemplazo y conservación del anterior.
- [x] Migraciones aplicadas en PostgreSQL local y formato PHP comprobado.
- [x] Suite PostgreSQL completa: 164 pruebas y 723 comprobaciones; compilación React correcta.
- [x] Recorrido en navegador: visitante, registro, conservación, checkout, pedido, modificación e historial.
- [x] Elección de carritos comprobada en navegador; cierre de sesión sin exposición de la selección privada.
- [x] Diseño revisado en escritorio, móvil de 320/390 píxeles y tableta de 768 píxeles, sin desbordamiento horizontal.
- [x] Datos ficticios de la prueba manual retirados sin modificar cuentas iniciales ni catálogo.

## F06–F08 — Funcionalidades y validación

- [ ] F06: pagos simulados y confirmación.
- [ ] F07: atención, seguimiento y cancelación elegible.
- [ ] F08: validación integral y entrega.
