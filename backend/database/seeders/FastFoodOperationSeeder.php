<?php

namespace Database\Seeders;

use App\Jobs\GenerateInvoice;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\DemoCard;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CartSummary;
use App\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use RuntimeException;

/**
 * Operación completa de «Fast Food» con personas ficticias pero verosímiles: despachadores, repartidores y
 * clientes con su tarjeta, y 29 pedidos en todas las etapas del flujo (entregados, en camino, en preparación,
 * pendiente de pago y rechazado), con su historial de atención, el repartidor asignado y el comprobante en PDF.
 *
 * Los datos de las personas, las contraseñas y las tarjetas están documentados en Docs/DATOS_DEMOSTRACION.md.
 * Repetirlo no duplica nada: si el negocio ya tiene pedidos, solo se aseguran las cuentas.
 */
class FastFoodOperationSeeder extends Seeder
{
    public const CUSTOMER_PASSWORD = 'cliente123';

    public const DISPATCHER_PASSWORD = 'despacho123';

    public const COURIER_PASSWORD = 'reparto123';

    /** Saldo ficticio con el que arranca la tarjeta de cada cliente (se descuenta lo ya comprado). */
    public const CARD_INITIAL_BALANCE = '150.00';

    public const CARD_EXPIRY = '12/35';

    public const CARD_CVV = '123';

    /** Prefijo ficticio de 14 dígitos; los dos últimos identifican al cliente (10 a 19). */
    private const CARD_PREFIX = '91000000000000';

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Los datos de demostración solo se cargan en local o testing.');
        }

        $this->call(FastFoodSeeder::class);

        $tenant = Tenant::where('slug', FastFoodSeeder::SLUG)->firstOrFail();
        $paidOrderIds = [];

        DB::transaction(function () use ($tenant, &$paidOrderIds): void {
            app(TenantContext::class)->run($tenant, function () use ($tenant, &$paidOrderIds): void {
                $staff = $this->staff($tenant);
                $customers = $this->customers($tenant);

                if (Order::query()->exists()) {
                    return;
                }

                $paidOrderIds = $this->orders($staff, $customers);
            });
        });

        // El comprobante lo genera la cola, igual que cuando se paga desde la aplicación.
        foreach ($paidOrderIds as $orderId) {
            GenerateInvoice::dispatch($orderId, $tenant->id);
        }
    }

    /** @return array{dispatchers: list<User>, couriers: list<User>} */
    private function staff(Tenant $tenant): array
    {
        $since = now()->subDays(30);
        $dispatchers = [];
        foreach ([
            ['Andrea Pazmiño Ruiz', 'andrea.pazmino@gmail.com'],
            ['Fernando Guevara Lema', 'fernando.guevara@hotmail.com'],
        ] as [$name, $email]) {
            $dispatchers[] = $this->account($tenant, 'dispatcher', $name, $email, self::DISPATCHER_PASSWORD, $since);
        }

        $couriers = [];
        foreach ([
            ['Diego Armijos Vera', 'diego.armijos@gmail.com'],
            ['Kevin Troya Maldonado', 'kevin.troya@outlook.com'],
            ['Josué Cevallos Yánez', 'josue.cevallos@gmail.com'],
            ['Paola Guerrón Tapia', 'paola.guerron@hotmail.com'],
        ] as [$name, $email]) {
            $couriers[] = $this->account($tenant, 'delivery', $name, $email, self::COURIER_PASSWORD, $since);
        }
        // Una cuenta de repartidor desactivada, para comprobar que no se puede asignar.
        $this->account($tenant, 'delivery', 'Ricardo Salazar Mena', 'ricardo.salazar@gmail.com', self::COURIER_PASSWORD, $since, false);

        return ['dispatchers' => $dispatchers, 'couriers' => $couriers];
    }

    /** @return array<string, array{user: User, card: DemoCard, number: string, profile: array<string, mixed>}> */
    private function customers(Tenant $tenant): array
    {
        $customers = [];
        $position = 0;
        foreach ($this->customerProfiles() as $key => $profile) {
            $user = $this->account($tenant, 'customer', $profile['name'], $profile['email'], self::CUSTOMER_PASSWORD, now()->subDays(20 - $position));
            $number = self::CARD_PREFIX.str_pad((string) (10 + $position), 2, '0', STR_PAD_LEFT);
            $customers[$key] = ['user' => $user, 'card' => $this->card($number, $profile['name']), 'number' => $number, 'profile' => $profile];
            $position++;
        }

        return $customers;
    }

    private function account(Tenant $tenant, string $role, string $name, string $email, string $password, Carbon $since, bool $active = true): User
    {
        $user = $tenant->users()->firstOrNew(['email' => $email]);

        if ($user->exists) {
            if ($user->role !== $role) {
                throw new RuntimeException('El correo '.$email.' ya pertenece a una cuenta con otro rol.');
            }

            return $user;
        }

        $user->name = $name;
        $user->password = $password;
        $user->role = $role;
        $user->is_active = $active;
        $user->created_at = $since;
        $user->updated_at = $since;
        $user->save();

        return $user;
    }

    private function card(string $number, string $holder): DemoCard
    {
        $card = DemoCard::firstOrNew(['number_digest' => DemoCard::digest($number)]);

        if (! $card->exists) {
            $card->fill([
                'last_four' => substr($number, -4), 'holder_name' => $this->holderName($holder),
                'expires_on' => '2035-12-31', 'cvv_hash' => Hash::make(self::CARD_CVV),
                'balance' => self::CARD_INITIAL_BALANCE, 'is_active' => true,
            ])->save();
        }

        return $card;
    }

    /** El titular va en mayúsculas y sin tildes, como se digita en el formulario de pago. */
    private function holderName(string $name): string
    {
        return mb_strtoupper(Str::ascii($name));
    }

    /**
     * Crea los pedidos en orden cronológico, de modo que los números crecen con el tiempo.
     *
     * @param  array{dispatchers: list<User>, couriers: list<User>}  $staff
     * @param  array<string, array{user: User, card: DemoCard, number: string, profile: array<string, mixed>}>  $customers
     * @return list<int> Los pedidos pagados, que necesitan comprobante.
     */
    private function orders(array $staff, array $customers): array
    {
        $specs = collect($this->orderSpecs())
            ->map(fn (array $spec, int $position): array => $spec + ['position' => $position, 'at' => $this->moment($spec['when'])])
            ->sortBy(fn (array $spec): int => $spec['at']->getTimestamp())
            ->values();

        $carts = [];
        $revisions = [];
        $spent = [];
        $paidOrderIds = [];

        foreach ($specs as $spec) {
            $key = $spec['customer'];
            $customer = $customers[$key];
            $carts[$key] ??= Cart::firstOrCreate(['user_id' => $customer['user']->id]);
            $revisions[$key] ??= 1;

            $order = $this->placeOrder($spec, $customer, $carts[$key], $revisions[$key], $staff);
            $paid = $order->payment_status === 'paid';
            if ($paid) {
                $revisions[$key]++;
                $paidOrderIds[] = $order->id;
                $spent[$key] = ($spent[$key] ?? 0) + CartSummary::cents($order->total);
            } else {
                // Lo que el cliente aún no pagó sigue en su carrito, como en la aplicación.
                $this->fillCart($carts[$key], $spec['items']);
            }
        }

        foreach ($this->basketSpecs() as $key => $items) {
            $carts[$key] ??= Cart::firstOrCreate(['user_id' => $customers[$key]['user']->id]);
            $this->fillCart($carts[$key], $items);
        }

        foreach ($customers as $key => $customer) {
            if (isset($carts[$key])) {
                $carts[$key]->revision = $revisions[$key] ?? 1;
                $carts[$key]->save();
            }
            $customer['card']->balance = CartSummary::money(CartSummary::cents(self::CARD_INITIAL_BALANCE) - ($spent[$key] ?? 0));
            $customer['card']->save();
        }

        return $paidOrderIds;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  array{user: User, card: DemoCard, number: string, profile: array<string, mixed>}  $customer
     * @param  array{dispatchers: list<User>, couriers: list<User>}  $staff
     */
    private function placeOrder(array $spec, array $customer, Cart $cart, int $revision, array $staff): Order
    {
        $profile = $customer['profile'];
        $status = $spec['status'];
        $paid = in_array($status, ['preparing', 'on_way', 'delivered'], true);
        $retried = $spec['retried'] ?? false;
        $position = $spec['position'];
        $createdAt = $spec['at'];

        // Los tiempos de cada paso: pago, salida del local y entrega.
        $declinedAt = $createdAt->copy()->addMinutes(2);
        $paidAt = $createdAt->copy()->addMinutes($retried ? 4 : 2);
        $dispatchedAt = $paidAt->copy()->addMinutes(10 + ($position * 3) % 9);
        $deliveredAt = $dispatchedAt->copy()->addMinutes(15 + ($position * 7) % 16);
        $lastEventAt = match ($status) {
            'delivered' => $deliveredAt,
            'on_way' => $dispatchedAt,
            'preparing' => $paidAt,
            default => $retried || $status === 'failed' ? $declinedAt : $createdAt,
        };

        $lines = [];
        $totalCents = 0;
        foreach ($spec['items'] as $name => $quantity) {
            $product = Product::where('name', $name)->firstOrFail();
            $lines[] = [$product, $quantity];
            $totalCents += CartSummary::cents($product->price) * $quantity;
        }

        $order = new Order;
        $order->fill([
            'customer_id' => $customer['user']->id, 'cart_id' => $cart->id, 'cart_revision' => $revision,
            'checkout_key' => $this->uuid('checkout', $position), 'payment_status' => $paid ? 'paid' : $status,
            'fulfillment_status' => $paid ? $status : null, 'total' => CartSummary::money($totalCents),
            'billing_name' => $profile['name'], 'billing_email' => $profile['email'],
            'document_number' => $this->identityNumber($profile['document']), 'delivery_phone' => $profile['phone'],
            'delivery_address' => $profile['address'], 'delivery_reference' => $profile['reference'],
            'delivery_lat' => $profile['lat'], 'delivery_lng' => $profile['lng'],
        ]);
        $order->request_hash = hash('sha256', json_encode([$profile['email'], $spec['items'], $position], JSON_THROW_ON_ERROR));
        if (in_array($status, ['on_way', 'delivered'], true)) {
            $order->delivery_id = $staff['couriers'][$spec['courier']]->id;
        }
        $order->created_at = $createdAt;
        $order->updated_at = $lastEventAt;
        $order->save();

        foreach ($lines as [$product, $quantity]) {
            $item = new OrderItem(['order_id' => $order->id, 'product_id' => $product->id, 'product_name' => $product->name, 'unit_price' => $product->price, 'quantity' => $quantity]);
            $item->created_at = $createdAt;
            $item->updated_at = $createdAt;
            $item->save();
        }

        $attempts = [];
        if ($retried || $status === 'failed') {
            $attempts[] = ['declined', 'invalid_details', $declinedAt, '321'];
        }
        if ($paid) {
            $attempts[] = ['approved', 'approved', $paidAt, self::CARD_CVV];
        }
        foreach ($attempts as $number => [$outcome, $code, $at, $cvv]) {
            $attempt = new PaymentAttempt(['order_id' => $order->id, 'demo_card_id' => $customer['card']->id, 'request_key' => $this->uuid('payment-'.$number, $position),
                'request_digest' => $this->paymentDigest($customer['number'], $profile['name'], $cvv), 'attempt_number' => $number + 1,
                'outcome' => $outcome, 'result_code' => $code, 'amount' => $order->total]);
            $attempt->created_at = $at;
            $attempt->updated_at = $at;
            $attempt->save();
        }

        if ($paid) {
            $dispatcher = $staff['dispatchers'][$spec['dispatcher']];
            $steps = [[null, 'preparing', $customer['user'], $paidAt]];
            if (in_array($status, ['on_way', 'delivered'], true)) {
                $steps[] = ['preparing', 'on_way', $dispatcher, $dispatchedAt];
            }
            if ($status === 'delivered') {
                $steps[] = ['on_way', 'delivered', $staff['couriers'][$spec['courier']], $deliveredAt];
            }
            foreach ($steps as [$from, $to, $actor, $at]) {
                $entry = new OrderStatusHistory(['order_id' => $order->id, 'actor_id' => $actor->id, 'from_status' => $from, 'to_status' => $to]);
                $entry->created_at = $at;
                $entry->save();
            }
        }

        return $order;
    }

    /** @param  array<string, int>  $items */
    private function fillCart(Cart $cart, array $items): void
    {
        foreach ($items as $name => $quantity) {
            CartItem::create(['cart_id' => $cart->id, 'product_id' => Product::where('name', $name)->firstOrFail()->id, 'quantity' => $quantity]);
        }
    }

    /** Mismo cálculo que el simulador de pagos, para que el intento guardado sea coherente con la tarjeta. */
    private function paymentDigest(string $number, string $holder, string $cvv): string
    {
        return hash_hmac('sha256', json_encode([$number, $this->holderName($holder), self::CARD_EXPIRY, $cvv], JSON_THROW_ON_ERROR), app('encrypter')->getKey());
    }

    private function uuid(string $purpose, int $position): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_DNS, 'fast-food-demo:'.$purpose.':'.$position)->toString();
    }

    /** Cédula con el dígito verificador correcto, a partir de sus primeros nueve dígitos. */
    private function identityNumber(string $firstNine): string
    {
        $sum = 0;
        foreach (str_split($firstNine) as $position => $digit) {
            $product = (int) $digit * ($position % 2 === 0 ? 2 : 1);
            $sum += $product > 9 ? $product - 9 : $product;
        }

        return $firstNine.((10 - $sum % 10) % 10);
    }

    /** @param  array{days?: int, at?: string, minutes?: int}  $when */
    private function moment(array $when): Carbon
    {
        if (isset($when['minutes'])) {
            return now()->subMinutes($when['minutes']);
        }

        [$hour, $minute] = array_map('intval', explode(':', $when['at']));

        return now(config('business.timezone'))->subDays($when['days'])->setTime($hour, $minute)
            ->setTimezone(config('app.timezone'));
    }

    /** @return array<string, array<string, mixed>> */
    private function customerProfiles(): array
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
    private function orderSpecs(): array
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
    private function basketSpecs(): array
    {
        return ['camila' => ['Salchipapa Clásica' => 1, 'Cola con Hielo' => 1]];
    }
}
