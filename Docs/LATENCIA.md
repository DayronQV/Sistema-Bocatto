# Lentitud de la aplicación: causas y correcciones

**Fecha de revisión:** 4 de diciembre de 2026.

**Entorno:** desarrollo local con Windows, Docker, Laravel, React y PostgreSQL.

## ¿Qué problema se presentaba?

La aplicación daba la sensación de quedarse esperando al abrir el catálogo, cargar fotografías o modificar el carrito. Aunque tenemos pocos productos, cada pantalla necesita varias solicitudes: consultar los datos, comprobar la sesión y obtener las imágenes.

La demora se acumulaba entre esas solicitudes. Durante la revisión no se observaron bloqueos ni saturación de PostgreSQL; las correcciones se concentraron en la ejecución de PHP, la lectura de archivos y las llamadas del navegador.

## 1. Laravel leía sus dependencias desde Windows

Laravel utiliza muchos archivos de la carpeta `vendor`. Esa carpeta estaba compartida desde Windows hacia el contenedor. Leer repetidamente tantos archivos a través de esa conexión añadía trabajo a cada solicitud.

**Corrección:** las dependencias PHP se guardan en el volumen Docker `backend_vendor`, dentro del entorno Linux del contenedor. Se conservaron sus versiones y la carpeta original de Windows. El código del proyecto continúa disponible para editarlo desde Visual Studio Code.

**¿En qué ayuda?** PHP puede acceder a sus dependencias sin recorrer continuamente la carpeta compartida de Windows. Es el mismo criterio que ya utilizamos con el volumen `node_modules` del frontend.

## 2. Las solicitudes formaban una fila en PHP

El servidor de desarrollo atendía con un solo proceso. Mientras ese proceso entregaba una fotografía, otra consulta podía quedar esperando. Era parecido a tener una sola caja atendiendo todas las operaciones.

**Corrección:** se configuraron cuatro trabajadores PHP y se activó OPcache. Los trabajadores permiten atender varias solicitudes a la vez; OPcache reutiliza el código PHP ya compilado, evitando repetir esa preparación en cada petición.

La configuración sigue comprobando los cambios del código para que podamos continuar desarrollando normalmente. La mejora se comprobó junto con el volumen interno de dependencias; habilitar OPcache por sí solo no resolvía el coste de leer archivos desde Windows.

## 3. Las fotografías se descargaban repetidamente

Las ocho imágenes de productos suman aproximadamente **17,8 MB**. Antes, sus respuestas usaban `no-store`, por lo que el navegador no podía conservarlas para reutilizarlas al navegar.

**Corrección:** las fotografías del catálogo utilizan caché privada y una identificación de su versión llamada **ETag**. Antes de reutilizar una imagen, el navegador pregunta al servidor si sigue vigente. Si no cambió, el servidor responde **HTTP 304** y no vuelve a enviar el archivo completo.

**¿En qué ayuda?** Volver a mostrar el catálogo ya no obliga a descargar de nuevo todas sus fotografías. La primera visita todavía descarga los archivos originales: esta corrección no redujo su tamaño ni cambió su calidad.

La API comprueba el negocio y la visibilidad del producto antes de responder, incluso si el navegador ya tiene una copia. Las imágenes administrativas conservan `no-store`.

## 4. Cada modificación repetía una consulta de seguridad

Antes de cada escritura, React consultaba el token CSRF y después enviaba la operación. Por ejemplo, aumentar una cantidad necesitaba una solicitud para obtener el token y otra para actualizar el carrito.

**Corrección:** el token de la sesión se conserva únicamente en memoria y se reutiliza. Si varias operaciones necesitan cargarlo al mismo tiempo, comparten una sola consulta. Se invalida al cambiar la autenticación o la contraseña, y ante una sesión o un token rechazados.

**¿En qué ayuda?** Las modificaciones siguientes evitan esa consulta adicional. La protección CSRF sigue presente en cada escritura. Si el servidor rechaza el token con HTTP 419, se renueva y se reintenta una sola vez; ese rechazo ocurre antes de ejecutar el controlador.

## 5. El catálogo esperaba antes de solicitar sus datos

La consulta de productos tenía una espera de **250 milisegundos** incluso al abrir inicialmente el catálogo.

**Corrección:** se eliminó esa espera cuando no hay texto ni precios escritos en los filtros. Se conserva al escribir búsquedas o importes, para evitar enviar una consulta por cada tecla.

**¿En qué ayuda?** La carga inicial empieza antes, manteniendo un pequeño margen de espera donde sí resulta útil.

## Resultados comprobados

Se midieron solicitudes HTTP dentro de la red de Docker, sin ejecutar pruebas simultáneamente durante la comparación final.

| Comprobación | Antes | Después |
| --- | --- | --- |
| Recibir las ocho imágenes en una tanda de solicitudes | Aproximadamente 3,0 segundos | Aproximadamente 0,93 segundos |
| Contenido de imagen transferido al volver a validarlas sin cambios | Se volvían a enviar unos 17,8 MB | 0 bytes de contenido de imagen; respuestas HTTP 304 |
| Tiempo de esa validación de las ocho imágenes | Se descargaban de nuevo | Aproximadamente 0,50 segundos |

La consulta del catálogo respondió alrededor de **0,10 segundos** en la medición final. Estos valores corresponden a este entorno local; no representan el tiempo completo de pintar una pantalla ni una garantía de rendimiento en producción.

También se verificó lo siguiente:

- **187 pruebas de Laravel**, con **961 comprobaciones**, correctas.
- **7 pruebas del cliente HTTP**, correctas: reutilización del token, solicitudes simultáneas, renovación y errores.
- Compilación de React correcta.
- Revisión en navegador: catálogo, fotografías, agregar productos, cambiar cantidades, retirar productos y recargar, sin errores de consola.
- Pruebas de imágenes y pagos concurrentes correctas con el volumen interno ya activo.

## ¿Dónde está implementado?

| Archivo | Responsabilidad |
| --- | --- |
| `compose.dev.yaml` | Volumen `backend_vendor` y trabajadores PHP. |
| `docker/app/Dockerfile` y `docker/app/development.ini` | Arranque del servidor y OPcache para desarrollo. |
| `backend/app/Services/CatalogImages.php` y `backend/app/Http/Controllers/ProductImageController.php` | Revalidación de fotografías después de comprobar el acceso. |
| `frontend/src/services/api.js` | Reutilización y renovación del token CSRF. |
| `frontend/src/pages/CatalogPage.jsx` | Espera de búsqueda aplicada solo cuando corresponde. |
| `backend/tests/Feature/CatalogTest.php` y `frontend/tests/api.test.mjs` | Comprobaciones de caché, aislamiento y cliente HTTP. |

## Para continuar trabajando

Composer se ejecuta en el servicio `app`, para instalar dependencias en el volumen interno. La instalación y los comandos habituales están en [README](../README.md).

Editar archivos PHP no requiere reiniciar el contenedor: OPcache comprueba sus cambios (cada 2 segundos). Si se modifica `backend/.env` o algo dentro de `backend/config/`, se aplica con:

```powershell
docker compose -f compose.dev.yaml restart app
```

Esto se debe a que el servidor usa `--no-reload` para permitir los trabajadores. Si se modifica el Dockerfile o la configuración PHP copiada a la imagen, se reconstruye con:

```powershell
docker compose -f compose.dev.yaml up -d --build app
```

## Segunda ronda: clic inmediato (diciembre de 2026)

**Causa.** `./backend` llega desde Windows por un sistema de archivos lento (9p). En cada solicitud Laravel leía `.env` y unos quince archivos de `config/`, y OPcache comprobaba la fecha de cada archivo PHP (`revalidate_freq=0`). Eso costaba entre 200 y 400 ms por llamada, antes de ejecutar la lógica. Además:

- `ProductsPage` esperaba 220 ms de «antirrebote» aunque no se estuviera escribiendo nada, incluso al abrir la pantalla.
- Cada pantalla pedía sus datos recién al montarse, tras el clic.

**Cambios.**

| Dónde | Cambio |
| --- | --- |
| `compose.dev.yaml` (servicio `app`) | Al arrancar genera una caché de configuración dentro del contenedor (`APP_CONFIG_CACHE=/tmp/bocatto-config.php`) y sirve con `php -S` usando `opcache.revalidate_freq=2` y `realpath_cache_ttl=600`. `artisan` y las pruebas no usan esa caché. |
| `frontend/src/services/api.js` | `prefetch(path)`: respuesta pedida por adelantado, válida 8 s, usada una vez y descartada por cualquier escritura (POST, PATCH, DELETE) o 401. |
| `frontend/src/components/AppShell.jsx` | Al pasar el cursor, enfocar o presionar un enlace del menú se piden los datos de esa pantalla. |
| `frontend/src/pages/ProductsPage.jsx` | El antirrebote solo se aplica al escribir una búsqueda. |
| `frontend/tests/api.test.mjs` | Pruebas del uso único e invalidación de lo pedido por adelantado. |

**Resultado medido (servidor local).** `/api/status`: de 200–400 ms a unos 60–120 ms. Sesión iniciada (`/auth/me`, `/admin/products`): 70–170 ms. El resto del tiempo es PostgreSQL y el propio PHP.

**Límite conocido.** Mientras el código viva en una carpeta de Windows montada en Docker, siempre habrá cierto costo por archivo. Para llegar a ~10–30 ms, el proyecto tendría que estar en el sistema de archivos de WSL2 (por ejemplo `\wsl$\...`).

## Revisión previa al VPS (8 de diciembre de 2026)

Antes de publicar se revisó el sistema completo, desde el login hasta el panel, y se corrigió lo que
iba a notarse con más usuarios o con una conexión real a Internet.

| Punto | Antes | Después |
| --- | --- | --- |
| Peso de las imágenes (semillas, login y catálogo) | 33,9 MB | 2,1 MB; cada foto del menú pesa ~140 KB |
| JavaScript inicial del navegador | 535 KB en un solo archivo | 274 KB; las pantallas y el mapa (Leaflet, 161 KB) se descargan al abrirlos |
| Verificación de una contraseña (bcrypt) | 331 ms (costo 12) | 63 ms (costo 10) |
| Login del personal (dominio central) | tres verificaciones bcrypt | dos, igual que un intento fallido: no se repite la que ya hizo la búsqueda del negocio |
| Estadísticas de despacho y reparto | 4 y 3 conteos por solicitud | 1 consulta agrupada cada una |
| Ventas de los últimos 7 días del panel | traía los pedidos a PHP | PostgreSQL agrupa por día local del negocio |
| Índices de pedidos y usuarios | faltaban para las colas de despacho y reparto y para buscar por correo | `orders_queue_idx`, `orders_delivery_idx`, `users_email_lookup_idx` |

**Imágenes.** Al subir una foto el servidor la reduce a 1000 px de lado mayor y la guarda en WebP
(`App\Services\CatalogImages`). El catálogo entrega la dirección con `?v=` (la versión del producto); esa
dirección se guarda una semana en el navegador, mientras que sin versión se sigue revalidando la
visibilidad en cada visita. Las fotos subidas antes se convierten con `php artisan catalog:optimize-images`
(se puede repetir: no vuelve a tocar lo ya optimizado).

**Contraseñas.** El costo de bcrypt se controla con `BCRYPT_ROUNDS`. Las cuentas ya creadas conservan su
hash anterior (costo 12) hasta que cambien su contraseña; las nuevas y las sembradas usan el valor actual.

**Producción.** El entorno de desarrollo (`php artisan serve`, Vite en desarrollo, depuración activa) es
más lento que un servidor real. `docker-compose.prod.yml` usa PHP-FPM con OPcache, nginx, Redis y las cachés
de Laravel; ver `Docs/DESPLIEGUE_VPS.md`. Con esa pila, en la máquina de desarrollo, el panel del administrador
responde en ~50 ms y el login en ~280 ms (de los cuales ~120 ms son las dos verificaciones bcrypt).
