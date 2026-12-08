# Datos de demostración de Fast Food

Todo es **ficticio** y solo existe en local o testing (`FastFoodSeeder` + `FastFoodOperationSeeder`). Las personas,
correos, cédulas, teléfonos y direcciones están inventados, aunque parecen reales; ningún correo recibe mensajes.

```powershell
# Recrear todo el entorno local con estos datos (borra los datos locales)
docker compose exec -T app php artisan migrate:fresh --seed --force

# Cargar solo la operación de Fast Food sin borrar nada (si ya hay pedidos, no los vuelve a crear)
docker compose exec -T app php artisan db:seed --class=FastFoodOperationSeeder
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
