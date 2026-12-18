# Datos de demostración de Fast Food y Burger City

Todo es **ficticio**: lo cargan los seeders en local (`php artisan migrate:fresh --seed --force`) y en el servidor de
demostración. Las personas, correos, cédulas, teléfonos y direcciones están inventados, aunque parecen reales;
ningún correo recibe mensajes.

## Acceso rápido

El **personal** (administradores, despachadores y repartidores) y el superadministrador inician sesión por el acceso
central (`http://localhost:5173` en local); los **clientes**, en la tienda de su negocio
(`http://fast-food.localhost:5173` o `http://burger-city.localhost:5173`). En el servidor de demostración el acceso
central es `https://incidenciasupse.site` y las tiendas, `https://fast-food.incidenciasupse.site` y
`https://burger-city.incidenciasupse.site`.

> Con el despliegue endurecido (`docker compose up -d --build`, ver el README) cambia el puerto `5173` por `8080`:
> acceso central `http://localhost:8080` y tiendas `http://fast-food.localhost:8080` y
> `http://burger-city.localhost:8080`. Las cuentas son las mismas.

| Rol | Negocio | Correo | Contraseña |
| --- | --- | --- | --- |
| Superadministrador (solo local) | Plataforma | `superadmin@bocatto.example` | `Bocatto#Admin2026` |
| Administrador | Fast Food | `fastfood@gmail.com` | `fastfood123` |
| Despachador | Fast Food | `andrea.pazmino@gmail.com` | `despacho123` |
| Repartidor | Fast Food | `diego.armijos@gmail.com` | `reparto123` |
| Cliente | Fast Food | `mateo.andrade@gmail.com` | `cliente123` |
| Administrador | Burger City | `burgercity@gmail.com` | `burgercity123` |
| Despachador | Burger City | `veronica.plaza@gmail.com` | `despacho123` |
| Repartidor | Burger City | `jhon.alvarado@gmail.com` | `reparto123` |
| Cliente | Burger City | `lucia.vera@gmail.com` | `cliente123` |

Cada negocio tiene además un segundo despachador y más repartidores y clientes, listados más abajo. En el servidor
de demostración el superadministrador usa la cuenta definida en su configuración privada.

### Tarjetas de prueba rápidas

Todas vencen en `12/35`, con CVV `123` y titular `CLIENTE DE PRUEBA`. Son tarjetas compartidas del negocio, útiles con
cualquier cuenta de cliente.

| Negocio | Con saldo (200,00 USD) | Sin saldo (0,00 USD: el pago se rechaza) |
| --- | --- | --- |
| Fast Food | `9000000000000001` | `9000000000000006` |
| Burger City | `9300000000000001` | `9300000000000006` |

```powershell
# Recrear todo el entorno local con estos datos (borra los datos locales)
docker compose -f compose.dev.yaml exec -T app php artisan migrate:fresh --seed --force

# Cargar solo la operación de Fast Food sin borrar nada (si ya hay pedidos, no los vuelve a crear)
docker compose -f compose.dev.yaml exec -T app php artisan db:seed --class=FastFoodOperationSeeder
```

Los clientes entran en `http://fast-food.localhost:5173/`; el personal, por el acceso central `http://localhost:5173/`.

## Contraseñas

| Rol | Contraseña |
|---|---|
| Administrador (`fastfood@gmail.com`) | `fastfood123` |
| Despachadores | `despacho123` |
| Repartidores | `reparto123` |
| Clientes | `cliente123` |

## Personal

| Rol | Nombre | Correo |
|---|---|---|
| Despachador | Andrea Pazmiño Ruiz | andrea.pazmino@gmail.com |
| Despachador | Fernando Guevara Lema | fernando.guevara@hotmail.com |
| Repartidor | Diego Armijos Vera | diego.armijos@gmail.com |
| Repartidor | Kevin Troya Maldonado | kevin.troya@outlook.com |
| Repartidor | Josué Cevallos Yánez | josue.cevallos@gmail.com |
| Repartidor | Paola Guerrón Tapia | paola.guerron@hotmail.com |
| Repartidor (desactivado) | Ricardo Salazar Mena | ricardo.salazar@gmail.com |

## Clientes y tarjetas

Cada cliente tiene una tarjeta ficticia del simulador de pagos. Todas vencen en `12/35`, con CVV `123`; el titular se escribe
en mayúsculas y sin tildes. Arrancan con 150,00 USD y el saldo ya descuenta lo comprado.

| Cliente | Correo | Tarjeta | Pedidos |
|---|---|---|---|
| Mateo Andrade Cruz | mateo.andrade@gmail.com | 9100000000000010 | 2 entregados, 1 en camino, 1 en preparación |
| Camila Ortega Salinas | camila.ortega@hotmail.com | 9100000000000011 | 2 entregados (uno con un pago rechazado antes), 1 en camino; carrito con productos |
| Sebastián Rivadeneira Páez | sebastian.rivadeneira@outlook.com | 9100000000000012 | 2 entregados, 1 en preparación |
| Valentina Mora Paredes | valentina.mora@gmail.com | 9100000000000013 | 2 entregados, 1 en preparación |
| Nicolás Espinoza Duque | nicolas.espinoza@gmail.com | 9100000000000014 | 1 entregado, 1 en camino, 1 en preparación |
| Daniela Cárdenas Loor | daniela.cardenas@hotmail.com | 9100000000000015 | 1 entregado, 1 en camino, 1 con pago rechazado |
| Santiago Benalcázar Rueda | santiago.benalcazar@gmail.com | 9100000000000016 | 1 entregado, 1 en camino, 1 pendiente de pago |
| Paula Montalvo Garzón | paula.montalvo@outlook.com | 9100000000000017 | 1 entregado, 1 en camino, 1 pendiente de pago |
| Emilia Zambrano Cedeño | emilia.zambrano@gmail.com | 9100000000000018 | 1 entregado, 1 en preparación |
| Joaquín Torres Játiva | joaquin.torres@hotmail.com | 9100000000000019 | 1 entregado, 1 en preparación |

## Qué se puede probar

- **Despachador o administrador**: la lista de atención muestra 6 pedidos en preparación, 6 en camino y 14 entregados;
  enviar uno en preparación exige elegir un repartidor activo (Ricardo no aparece).
- **Repartidor**: ve solo sus pedidos. Diego tiene 2 en camino y 4 entregados; puede marcar uno en camino como entregado.
- **Cliente**: ve sus pedidos con su estado y descarga el comprobante. Santiago y Paula tienen un pedido por pagar con
  su tarjeta; Daniela tiene uno rechazado que puede reintentar.
- **Administrador**: el panel muestra ventas de los últimos siete días, pedidos por estado y el equipo.

### Tarjetas de práctica compartidas

Además de las de cada cliente, hay 20 tarjetas sin dueño (titular `CLIENTE DE PRUEBA`, `12/35`, CVV `123`) para probar pagos con cualquier cuenta:

| Tarjetas | Saldo |
|---|---|
| `9000000000000001` a `9000000000000005` y `9000000000000011` a `9000000000000020` (15) | 200,00 USD |
| `9000000000000006` a `9000000000000010` (5) | 0,00 USD: el pago se rechaza por fondos insuficientes |

---

# Burger City

Mismo esquema que Fast Food, con otras personas (de Guayaquil) y el **mismo menú, precios e imágenes** (solo la «Doble
Fast Food» se llama aquí «Doble Burger City»). Lo carga `BurgerCityOperationSeeder`, que también se ejecuta con
`migrate:fresh --seed`:

```powershell
# Cargar solo la operación de Burger City sin borrar nada (si ya hay pedidos, no los vuelve a crear)
docker compose -f compose.dev.yaml exec -T app php artisan db:seed --class=BurgerCityOperationSeeder
```

Los clientes entran y pueden **crear su cuenta** en `http://burger-city.localhost:5173/` (iniciar sesión o «Crear cuenta»);
el personal, por el acceso central `http://localhost:5173/` indicando el negocio.

El negocio y su administrador ya existen en el entorno local (los registró el superadministrador): el seeder **no toca** esa
cuenta ni el logo. Solo en una base nueva crea el negocio con un administrador de demostración
(`burgercity@gmail.com` / `burgercity123`).

## Contraseñas

| Rol | Contraseña |
|---|---|
| Despachadores | `despacho123` |
| Repartidores | `reparto123` |
| Clientes | `cliente123` |

## Personal

| Rol | Nombre | Correo |
|---|---|---|
| Despachador | Verónica Plaza Alcívar | veronica.plaza@gmail.com |
| Despachador | Ángel Burgos Tomalá | angel.burgos@hotmail.com |
| Repartidor | Jhon Alvarado Pincay | jhon.alvarado@gmail.com |
| Repartidor | Bryan Mite Quimí | bryan.mite@outlook.com |
| Repartidor | Wendy Chalén Franco | wendy.chalen@hotmail.com |
| Repartidor (desactivado) | Marcos Suárez Lindao | marcos.suarez@gmail.com |

## Clientes y tarjetas

Tarjetas ficticias que vencen en `12/35`, CVV `123`, titular en mayúsculas y sin tildes; arrancan con 150,00 USD y el saldo
ya descuenta lo comprado.

| Cliente | Correo | Tarjeta | Pedidos |
|---|---|---|---|
| Lucía Vera Mendoza | lucia.vera@gmail.com | 9200000000000010 | 2 entregados, 1 en camino, 1 en preparación |
| Andrés Macías Zambrano | andres.macias@hotmail.com | 9200000000000011 | 2 entregados (uno con un pago rechazado antes), 1 en preparación |
| Gabriela Palacios Idrovo | gabriela.palacios@outlook.com | 9200000000000012 | 2 entregados, 1 en preparación |
| Fabricio Intriago Solórzano | fabricio.intriago@gmail.com | 9200000000000013 | 1 entregado, 1 en camino, 1 pendiente de pago |
| Carolina Burgos Anchundia | carolina.burgos@gmail.com | 9200000000000014 | 1 entregado, 1 en camino, 1 en preparación; carrito con productos |
| Esteban Castro Villamar | esteban.castro@hotmail.com | 9200000000000015 | 1 entregado, 1 en camino, 1 con pago rechazado |
| Mónica Yagual Reyes | monica.yagual@outlook.com | 9200000000000016 | 1 entregado, 1 pendiente de pago |
| Martín Loor Cevallos | martin.loor@gmail.com | 9200000000000017 | 1 entregado, 1 en camino, 1 en preparación |

## Qué se puede probar

- **Despachador o administrador**: 5 pedidos en preparación, 5 en camino y 11 entregados; enviar uno exige elegir un
  repartidor activo (Marcos no aparece).
- **Repartidor**: Jhon tiene 2 en camino y 4 entregados; puede marcar uno en camino como entregado.
- **Cliente**: Fabricio y Mónica tienen un pedido por pagar con su tarjeta; Esteban tiene uno rechazado que puede reintentar.
- **Aislamiento**: ninguna de estas cuentas existe en Fast Food, ni los pedidos se mezclan entre los dos negocios.

### Tarjetas de práctica compartidas

En Burger City también existen las 20 tarjetas de práctica; además de las de cada cliente, hay 20 tarjetas sin dueño (titular `CLIENTE DE PRUEBA`, `12/35`, CVV `123`) para probar pagos con cualquier cuenta:

| Tarjetas | Saldo |
|---|---|
| `9300000000000001` a `9300000000000005` y `9300000000000011` a `9300000000000020` (15) | 200,00 USD |
| `9300000000000006` a `9300000000000010` (5) | 0,00 USD: el pago se rechaza por fondos insuficientes |
