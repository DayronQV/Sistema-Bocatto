<?php

namespace Database\Seeders;

/**
 * Operación completa de «Burger City»: 2 despachadores, 3 repartidores activos (y uno desactivado), 8 clientes con su
 * tarjeta y 24 pedidos en todas las etapas del flujo (11 entregados, 5 en camino, 5 en preparación, 2 por pagar y
 * 1 rechazado), con el mismo menú e imágenes que Fast Food. Los datos están documentados en Docs/DATOS_DEMOSTRACION.md.
 */
class BurgerCityOperationSeeder extends DemoOperationSeeder
{
    protected function slug(): string
    {
        return BurgerCitySeeder::SLUG;
    }

    protected function catalogSeeder(): string
    {
        return BurgerCitySeeder::class;
    }

    protected function cardPrefix(): string
    {
        return '92000000000000';
    }

    protected function uuidSeed(): string
    {
        return 'burger-city-demo';
    }

    protected function staffProfiles(): array
    {
        return [
            'dispatchers' => [
                ['Verónica Plaza Alcívar', 'veronica.plaza@gmail.com'],
                ['Ángel Burgos Tomalá', 'angel.burgos@hotmail.com'],
            ],
            'couriers' => [
                ['Jhon Alvarado Pincay', 'jhon.alvarado@gmail.com'],
                ['Bryan Mite Quimí', 'bryan.mite@outlook.com'],
                ['Wendy Chalén Franco', 'wendy.chalen@hotmail.com'],
            ],
            'inactiveCourier' => ['Marcos Suárez Lindao', 'marcos.suarez@gmail.com'],
        ];
    }

    protected function customerProfiles(): array
    {
        return [
            'lucia' => ['name' => 'Lucía Vera Mendoza', 'email' => 'lucia.vera@gmail.com', 'document' => '092158743', 'phone' => '0991204837',
                'address' => 'Cdla. Kennedy Norte, Av. Francisco de Orellana y Justino Cornejo', 'reference' => 'Edificio Plaza del Sol, departamento 7A', 'lat' => '-2.1698000', 'lng' => '-79.9054000'],
            'andres' => ['name' => 'Andrés Macías Zambrano', 'email' => 'andres.macias@hotmail.com', 'document' => '091876254', 'phone' => '0987345612',
                'address' => 'Urdesa Central, Víctor Emilio Estrada 612 y Ebanos', 'reference' => 'Casa amarilla con garaje doble', 'lat' => '-2.1740000', 'lng' => '-79.9035000'],
            'gabriela' => ['name' => 'Gabriela Palacios Idrovo', 'email' => 'gabriela.palacios@outlook.com', 'document' => '090942678', 'phone' => '0969128453',
                'address' => 'Cdla. Alborada, Etapa 10, Mz. 842 Villa 7', 'reference' => 'Junto al parque, casa esquinera blanca', 'lat' => '-2.1470000', 'lng' => '-79.9020000'],
            'fabricio' => ['name' => 'Fabricio Intriago Solórzano', 'email' => 'fabricio.intriago@gmail.com', 'document' => '092367415', 'phone' => '0998763204',
                'address' => 'Av. Carlos Julio Arosemena, Km 2,5', 'reference' => 'Edificio Torres del Río, piso 5, oficina 502', 'lat' => '-2.1810000', 'lng' => '-79.9260000'],
            'carolina' => ['name' => 'Carolina Burgos Anchundia', 'email' => 'carolina.burgos@gmail.com', 'document' => '091548236', 'phone' => '0983291760',
                'address' => 'Ciudad Celeste, Mz. 12 Villa 3, Samborondón', 'reference' => 'Conjunto privado, ingreso por la garita principal', 'lat' => '-2.1360000', 'lng' => '-79.8650000'],
            'esteban' => ['name' => 'Esteban Castro Villamar', 'email' => 'esteban.castro@hotmail.com', 'document' => '090735124', 'phone' => '0974520913',
                'address' => 'Centro, Av. 9 de Octubre y Boyacá', 'reference' => 'Local comercial en el segundo piso, frente al banco', 'lat' => '-2.1965000', 'lng' => '-79.8830000'],
            'monica' => ['name' => 'Mónica Yagual Reyes', 'email' => 'monica.yagual@outlook.com', 'document' => '092083657', 'phone' => '0961847325',
                'address' => 'Cdla. Guayacanes, Calle 3.ª y Av. 2.ª', 'reference' => 'Casa de dos plantas con portón verde', 'lat' => '-2.1590000', 'lng' => '-79.9120000'],
            'martin' => ['name' => 'Martín Loor Cevallos', 'email' => 'martin.loor@gmail.com', 'document' => '091329587', 'phone' => '0995061284',
                'address' => 'Los Ceibos, Av. del Bombero Km 6', 'reference' => 'Urbanización Ceibos Norte, casa 18', 'lat' => '-2.1750000', 'lng' => '-79.9420000'],
        ];
    }

    protected function orderSpecs(): array
    {
        return [
            // Entregados: ventas de los últimos días.
            ['customer' => 'lucia', 'status' => 'delivered', 'when' => ['days' => 6, 'at' => '12:40'], 'dispatcher' => 0, 'courier' => 0, 'items' => ['Doble Clásica' => 2, 'Cola Grande' => 2]],
            ['customer' => 'andres', 'status' => 'delivered', 'when' => ['days' => 6, 'at' => '19:45'], 'dispatcher' => 1, 'courier' => 1, 'retried' => true, 'items' => ['Pizza Pepperoni' => 1, 'Cola con Hielo' => 2]],
            ['customer' => 'gabriela', 'status' => 'delivered', 'when' => ['days' => 5, 'at' => '13:05'], 'dispatcher' => 0, 'courier' => 2, 'items' => ['Doble Burger City' => 2, 'Salchipapa Clásica' => 1]],
            ['customer' => 'fabricio', 'status' => 'delivered', 'when' => ['days' => 5, 'at' => '20:10'], 'dispatcher' => 1, 'courier' => 0, 'items' => ['Pepperoni Familiar' => 1, 'Cola Grande' => 2]],
            ['customer' => 'carolina', 'status' => 'delivered', 'when' => ['days' => 4, 'at' => '12:50'], 'dispatcher' => 0, 'courier' => 1, 'items' => ['Doble Clásica' => 1, 'Salchipapa Clásica' => 1, 'Cola con Hielo' => 1]],
            ['customer' => 'lucia', 'status' => 'delivered', 'when' => ['days' => 4, 'at' => '19:25'], 'dispatcher' => 1, 'courier' => 2, 'items' => ['Salchipapa para Compartir' => 1, 'Cola Grande' => 2]],
            ['customer' => 'esteban', 'status' => 'delivered', 'when' => ['days' => 3, 'at' => '13:15'], 'dispatcher' => 0, 'courier' => 0, 'items' => ['Doble Burger City' => 1, 'Cola con Hielo' => 1]],
            ['customer' => 'monica', 'status' => 'delivered', 'when' => ['days' => 3, 'at' => '20:35'], 'dispatcher' => 1, 'courier' => 1, 'items' => ['Pizza Pepperoni' => 2, 'Cola Grande' => 2]],
            ['customer' => 'martin', 'status' => 'delivered', 'when' => ['days' => 2, 'at' => '12:25'], 'dispatcher' => 0, 'courier' => 2, 'items' => ['Doble Burger City' => 2, 'Cola con Hielo' => 2]],
            ['customer' => 'andres', 'status' => 'delivered', 'when' => ['days' => 1, 'at' => '19:00'], 'dispatcher' => 1, 'courier' => 0, 'items' => ['Doble Clásica' => 1, 'Salchipapa Clásica' => 1, 'Cola Grande' => 1]],
            ['customer' => 'gabriela', 'status' => 'delivered', 'when' => ['minutes' => 140], 'dispatcher' => 0, 'courier' => 1, 'items' => ['Doble Clásica' => 1, 'Cola Grande' => 1]],
            // En camino: ya salieron del local con su repartidor.
            ['customer' => 'carolina', 'status' => 'on_way', 'when' => ['minutes' => 48], 'dispatcher' => 0, 'courier' => 0, 'items' => ['Pizza Pepperoni' => 1, 'Cola Grande' => 1]],
            ['customer' => 'lucia', 'status' => 'on_way', 'when' => ['minutes' => 44], 'dispatcher' => 1, 'courier' => 1, 'items' => ['Doble Burger City' => 2, 'Cola con Hielo' => 2]],
            ['customer' => 'martin', 'status' => 'on_way', 'when' => ['minutes' => 40], 'dispatcher' => 0, 'courier' => 2, 'items' => ['Salchipapa Clásica' => 2]],
            ['customer' => 'esteban', 'status' => 'on_way', 'when' => ['minutes' => 36], 'dispatcher' => 1, 'courier' => 0, 'items' => ['Pepperoni Familiar' => 1, 'Cola Grande' => 2]],
            ['customer' => 'fabricio', 'status' => 'on_way', 'when' => ['minutes' => 32], 'dispatcher' => 0, 'courier' => 1, 'items' => ['Doble Clásica' => 2, 'Salchipapa Clásica' => 1]],
            // En preparación: pagados, todavía en la cocina.
            ['customer' => 'andres', 'status' => 'preparing', 'when' => ['minutes' => 17], 'dispatcher' => 0, 'items' => ['Doble Burger City' => 1, 'Cola Grande' => 1]],
            ['customer' => 'gabriela', 'status' => 'preparing', 'when' => ['minutes' => 12], 'dispatcher' => 1, 'items' => ['Salchipapa para Compartir' => 1, 'Cola con Hielo' => 2]],
            ['customer' => 'carolina', 'status' => 'preparing', 'when' => ['minutes' => 9], 'dispatcher' => 0, 'items' => ['Pizza Pepperoni' => 1, 'Doble Clásica' => 1]],
            ['customer' => 'martin', 'status' => 'preparing', 'when' => ['minutes' => 6], 'dispatcher' => 1, 'items' => ['Pepperoni Familiar' => 1, 'Cola con Hielo' => 2]],
            ['customer' => 'lucia', 'status' => 'preparing', 'when' => ['minutes' => 3], 'dispatcher' => 0, 'items' => ['Doble Clásica' => 1, 'Salchipapa Clásica' => 1, 'Cola con Hielo' => 1]],
            // Sin pagar: siempre posteriores al último pedido pagado del cliente, porque el carrito sigue su curso.
            ['customer' => 'fabricio', 'status' => 'pending', 'when' => ['minutes' => 20], 'items' => ['Doble Burger City' => 1, 'Cola Grande' => 1]],
            ['customer' => 'monica', 'status' => 'pending', 'when' => ['minutes' => 15], 'items' => ['Pizza Pepperoni' => 1, 'Salchipapa Clásica' => 1]],
            ['customer' => 'esteban', 'status' => 'failed', 'when' => ['minutes' => 25], 'items' => ['Pepperoni Familiar' => 1, 'Cola con Hielo' => 2]],
        ];
    }

    protected function basketSpecs(): array
    {
        return ['carolina' => ['Salchipapa Clásica' => 1, 'Cola con Hielo' => 1]];
    }
}
