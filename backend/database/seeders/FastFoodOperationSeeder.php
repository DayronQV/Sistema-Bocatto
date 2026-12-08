<?php

namespace Database\Seeders;

/**
 * Operación completa de «Fast Food»: 2 despachadores, 4 repartidores activos (y uno desactivado), 10 clientes con su
 * tarjeta y 29 pedidos en todas las etapas del flujo (14 entregados, 6 en camino, 6 en preparación, 2 por pagar y
 * 1 rechazado). Los datos están documentados en Docs/DATOS_DEMOSTRACION.md.
 */
class FastFoodOperationSeeder extends DemoOperationSeeder
{
    protected function slug(): string
    {
        return FastFoodSeeder::SLUG;
    }

    protected function catalogSeeder(): string
    {
        return FastFoodSeeder::class;
    }

    protected function cardPrefix(): string
    {
        return '91000000000000';
    }

    protected function uuidSeed(): string
    {
        return 'fast-food-demo';
    }

    protected function staffProfiles(): array
    {
        return [
            'dispatchers' => [
                ['Andrea Pazmiño Ruiz', 'andrea.pazmino@gmail.com'],
                ['Fernando Guevara Lema', 'fernando.guevara@hotmail.com'],
            ],
            'couriers' => [
                ['Diego Armijos Vera', 'diego.armijos@gmail.com'],
                ['Kevin Troya Maldonado', 'kevin.troya@outlook.com'],
                ['Josué Cevallos Yánez', 'josue.cevallos@gmail.com'],
                ['Paola Guerrón Tapia', 'paola.guerron@hotmail.com'],
            ],
            'inactiveCourier' => ['Ricardo Salazar Mena', 'ricardo.salazar@gmail.com'],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    protected function customerProfiles(): array
    {
        return [
            'mateo' => ['name' => 'Mateo Andrade Cruz', 'email' => 'mateo.andrade@gmail.com', 'document' => '171384725', 'phone' => '0998214467',
                'address' => 'Av. República del Salvador N34-183 y Suecia', 'reference' => 'Edificio Torre Azul, departamento 5B', 'lat' => '-0.1766000', 'lng' => '-78.4870000'],
            'camila' => ['name' => 'Camila Ortega Salinas', 'email' => 'camila.ortega@hotmail.com', 'document' => '172046913', 'phone' => '0987653321',
                'address' => 'Calle Whymper E7-37 y Av. Orellana', 'reference' => 'Casa de dos pisos con portón negro', 'lat' => '-0.2002000', 'lng' => '-78.4868000'],
            'sebastian' => ['name' => 'Sebastián Rivadeneira Páez', 'email' => 'sebastian.rivadeneira@outlook.com', 'document' => '170875362', 'phone' => '0991472085',
                'address' => 'Av. Eloy Alfaro N32-540 y Portugal', 'reference' => 'Frente a la farmacia, segundo piso', 'lat' => '-0.1807000', 'lng' => '-78.4835000'],
            'valentina' => ['name' => 'Valentina Mora Paredes', 'email' => 'valentina.mora@gmail.com', 'document' => '171906248', 'phone' => '0969035518',
                'address' => 'Calle Isabel La Católica N24-562 y Coruña', 'reference' => 'Conjunto Los Álamos, casa 12', 'lat' => '-0.2021000', 'lng' => '-78.4903000'],
            'nicolas' => ['name' => 'Nicolás Espinoza Duque', 'email' => 'nicolas.espinoza@gmail.com', 'document' => '172351804', 'phone' => '0983307746',
                'address' => 'Av. 6 de Diciembre N36-119 y Naciones Unidas', 'reference' => 'Oficinas Edificio Citiplaza, piso 8', 'lat' => '-0.1769000', 'lng' => '-78.4817000'],
            'daniela' => ['name' => 'Daniela Cárdenas Loor', 'email' => 'daniela.cardenas@hotmail.com', 'document' => '170694187', 'phone' => '0995820143',
                'address' => 'Calle Pedro Vicente Maldonado S12-45', 'reference' => 'Tienda esquinera de color verde', 'lat' => '-0.2342000', 'lng' => '-78.5127000'],
            'santiago' => ['name' => 'Santiago Benalcázar Rueda', 'email' => 'santiago.benalcazar@gmail.com', 'document' => '171728036', 'phone' => '0978416692',
                'address' => 'Av. Mariana de Jesús E7-18 y Pasaje B', 'reference' => 'Casa blanca con rejas, timbre dorado', 'lat' => '-0.1958000', 'lng' => '-78.4881000'],
            'paula' => ['name' => 'Paula Montalvo Garzón', 'email' => 'paula.montalvo@outlook.com', 'document' => '172280415', 'phone' => '0962258374',
                'address' => 'Calle De los Cipreses N45-201 y Av. Real Audiencia', 'reference' => 'Conjunto Prados del Bosque, casa 4', 'lat' => '-0.1389000', 'lng' => '-78.4812000'],
            'emilia' => ['name' => 'Emilia Zambrano Cedeño', 'email' => 'emilia.zambrano@gmail.com', 'document' => '170963572', 'phone' => '0989704231',
                'address' => 'Av. Amazonas N39-61 y Pereira', 'reference' => 'Edificio Plaza Real, oficina 304', 'lat' => '-0.1699000', 'lng' => '-78.4807000'],
            'joaquin' => ['name' => 'Joaquín Torres Játiva', 'email' => 'joaquin.torres@hotmail.com', 'document' => '171497823', 'phone' => '0994176508',
                'address' => 'Calle Rumipamba E3-27 y Av. República', 'reference' => 'Departamentos Rumipamba, torre 2, piso 3', 'lat' => '-0.1851000', 'lng' => '-78.4846000'],
        ];
    }

    /**
     * Pedidos de la demostración: 14 entregados, 6 en camino, 6 en preparación, 2 por pagar y 1 rechazado.
     * `when` indica hace cuántos días y a qué hora (hora de Ecuador) o hace cuántos minutos se hizo el pedido.
     *
     * @return list<array<string, mixed>>
     */
    protected function orderSpecs(): array
    {
        return [
            // Entregados: ventas de los últimos siete días.
            ['customer' => 'mateo', 'status' => 'delivered', 'when' => ['days' => 6, 'at' => '12:35'], 'dispatcher' => 0, 'courier' => 0, 'items' => ['Doble Clásica' => 2, 'Cola Grande' => 2]],
            ['customer' => 'camila', 'status' => 'delivered', 'when' => ['days' => 6, 'at' => '19:50'], 'dispatcher' => 1, 'courier' => 1, 'retried' => true, 'items' => ['Pizza Pepperoni' => 1, 'Cola con Hielo' => 2]],
            ['customer' => 'sebastian', 'status' => 'delivered', 'when' => ['days' => 5, 'at' => '13:10'], 'dispatcher' => 0, 'courier' => 2, 'items' => ['Salchipapa Clásica' => 2, 'Cola con Hielo' => 2]],
            ['customer' => 'valentina', 'status' => 'delivered', 'when' => ['days' => 5, 'at' => '20:15'], 'dispatcher' => 1, 'courier' => 0, 'items' => ['Pepperoni Familiar' => 1, 'Cola Grande' => 2]],
            ['customer' => 'nicolas', 'status' => 'delivered', 'when' => ['days' => 4, 'at' => '12:55'], 'dispatcher' => 0, 'courier' => 3, 'items' => ['Doble Fast Food' => 1, 'Salchipapa Clásica' => 1, 'Cola con Hielo' => 1]],
            ['customer' => 'mateo', 'status' => 'delivered', 'when' => ['days' => 4, 'at' => '19:30'], 'dispatcher' => 0, 'courier' => 1, 'items' => ['Salchipapa para Compartir' => 1, 'Cola Grande' => 2]],
            ['customer' => 'daniela', 'status' => 'delivered', 'when' => ['days' => 3, 'at' => '13:20'], 'dispatcher' => 1, 'courier' => 2, 'items' => ['Doble Clásica' => 1, 'Cola con Hielo' => 1]],
            ['customer' => 'santiago', 'status' => 'delivered', 'when' => ['days' => 3, 'at' => '20:40'], 'dispatcher' => 1, 'courier' => 3, 'items' => ['Pizza Pepperoni' => 2, 'Cola Grande' => 2]],
            ['customer' => 'paula', 'status' => 'delivered', 'when' => ['days' => 2, 'at' => '12:30'], 'dispatcher' => 0, 'courier' => 0, 'items' => ['Doble Fast Food' => 2, 'Cola con Hielo' => 2]],
            ['customer' => 'camila', 'status' => 'delivered', 'when' => ['days' => 2, 'at' => '19:05'], 'dispatcher' => 1, 'courier' => 1, 'items' => ['Pepperoni Familiar' => 1, 'Salchipapa Clásica' => 1]],
            ['customer' => 'emilia', 'status' => 'delivered', 'when' => ['days' => 1, 'at' => '13:45'], 'dispatcher' => 0, 'courier' => 2, 'items' => ['Salchipapa Clásica' => 1, 'Doble Clásica' => 1, 'Cola Grande' => 1]],
            ['customer' => 'joaquin', 'status' => 'delivered', 'when' => ['days' => 1, 'at' => '20:20'], 'dispatcher' => 1, 'courier' => 3, 'items' => ['Pizza Pepperoni' => 1, 'Doble Fast Food' => 1, 'Cola con Hielo' => 2]],
            ['customer' => 'sebastian', 'status' => 'delivered', 'when' => ['minutes' => 150], 'dispatcher' => 0, 'courier' => 0, 'items' => ['Doble Clásica' => 1, 'Cola Grande' => 1]],
            ['customer' => 'valentina', 'status' => 'delivered', 'when' => ['minutes' => 120], 'dispatcher' => 1, 'courier' => 1, 'items' => ['Salchipapa para Compartir' => 1, 'Cola con Hielo' => 2]],
            // En camino: ya salieron del local con su repartidor.
            ['customer' => 'nicolas', 'status' => 'on_way', 'when' => ['minutes' => 50], 'dispatcher' => 0, 'courier' => 0, 'items' => ['Pizza Pepperoni' => 1, 'Cola Grande' => 1]],
            ['customer' => 'mateo', 'status' => 'on_way', 'when' => ['minutes' => 46], 'dispatcher' => 1, 'courier' => 1, 'items' => ['Doble Fast Food' => 2, 'Cola con Hielo' => 2]],
            ['customer' => 'daniela', 'status' => 'on_way', 'when' => ['minutes' => 42], 'dispatcher' => 0, 'courier' => 2, 'items' => ['Salchipapa Clásica' => 2]],
            ['customer' => 'santiago', 'status' => 'on_way', 'when' => ['minutes' => 38], 'dispatcher' => 1, 'courier' => 3, 'items' => ['Pepperoni Familiar' => 1, 'Cola Grande' => 2]],
            ['customer' => 'paula', 'status' => 'on_way', 'when' => ['minutes' => 34], 'dispatcher' => 0, 'courier' => 0, 'items' => ['Doble Clásica' => 2, 'Salchipapa Clásica' => 1]],
            ['customer' => 'camila', 'status' => 'on_way', 'when' => ['minutes' => 31], 'dispatcher' => 1, 'courier' => 1, 'items' => ['Pizza Pepperoni' => 1, 'Cola con Hielo' => 1]],
            // En preparación: pagados, todavía en la cocina.
            ['customer' => 'emilia', 'status' => 'preparing', 'when' => ['minutes' => 18], 'dispatcher' => 0, 'items' => ['Doble Fast Food' => 1, 'Cola Grande' => 1]],
            ['customer' => 'joaquin', 'status' => 'preparing', 'when' => ['minutes' => 14], 'dispatcher' => 1, 'items' => ['Salchipapa para Compartir' => 1, 'Cola con Hielo' => 2]],
            ['customer' => 'sebastian', 'status' => 'preparing', 'when' => ['minutes' => 11], 'dispatcher' => 0, 'items' => ['Pizza Pepperoni' => 1, 'Doble Clásica' => 1]],
            ['customer' => 'valentina', 'status' => 'preparing', 'when' => ['minutes' => 8], 'dispatcher' => 1, 'items' => ['Pepperoni Familiar' => 1, 'Cola con Hielo' => 2]],
            ['customer' => 'mateo', 'status' => 'preparing', 'when' => ['minutes' => 5], 'dispatcher' => 0, 'items' => ['Salchipapa Clásica' => 1, 'Cola Grande' => 1]],
            ['customer' => 'nicolas', 'status' => 'preparing', 'when' => ['minutes' => 3], 'dispatcher' => 1, 'items' => ['Doble Clásica' => 1, 'Salchipapa Clásica' => 1, 'Cola con Hielo' => 1]],
            // Sin pagar: siempre posteriores al último pedido pagado del cliente, porque el carrito sigue su curso.
            ['customer' => 'santiago', 'status' => 'pending', 'when' => ['minutes' => 20], 'items' => ['Doble Fast Food' => 1, 'Cola Grande' => 1]],
            ['customer' => 'paula', 'status' => 'pending', 'when' => ['minutes' => 15], 'items' => ['Pizza Pepperoni' => 1, 'Salchipapa Clásica' => 1]],
            ['customer' => 'daniela', 'status' => 'failed', 'when' => ['minutes' => 25], 'items' => ['Pepperoni Familiar' => 1, 'Cola con Hielo' => 2]],
        ];
    }

    /**
     * Clientes que solo tienen productos en el carrito, sin haber confirmado un pedido.
     *
     * @return array<string, array<string, int>>
     */
    protected function basketSpecs(): array
    {
        return ['camila' => ['Salchipapa Clásica' => 1, 'Cola con Hielo' => 1]];
    }
}
