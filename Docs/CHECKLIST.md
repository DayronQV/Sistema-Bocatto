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

- [ ] Especificar autenticación y recuperación de acceso por negocio.
- [ ] Implementar autenticación, roles y permisos.
- [ ] Implementar administración de trabajadores.

## F04–F08 — Funcionalidades y validación

- [ ] F04: administración y catálogo público.
- [ ] F05: carrito, checkout y registro del pedido.
- [ ] F06: pagos simulados y confirmación.
- [ ] F07: atención, seguimiento y cancelación elegible.
- [ ] F08: validación integral y entrega.
