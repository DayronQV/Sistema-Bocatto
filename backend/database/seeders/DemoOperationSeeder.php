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
 * Operación completa de un negocio de demostración con personas ficticias pero verosímiles: despachadores,
 * repartidores y clientes con su tarjeta, y pedidos en todas las etapas del flujo (entregados, en camino,
 * en preparación, pendiente de pago y rechazado), con su historial de atención, el repartidor asignado y el
 * comprobante en PDF. Cada negocio aporta sus personas y pedidos (FastFoodOperationSeeder,
 * BurgerCityOperationSeeder); la mecánica del flujo es la misma.
 *
 * Los datos de las personas, las contraseñas y las tarjetas están documentados en Docs/DATOS_DEMOSTRACION.md.
 * Repetirlo no duplica nada: si el negocio ya tiene pedidos, solo se aseguran las cuentas.
 */
abstract class DemoOperationSeeder extends Seeder
{
    public const CUSTOMER_PASSWORD = 'cliente123';

    public const DISPATCHER_PASSWORD = 'despacho123';

    public const COURIER_PASSWORD = 'reparto123';

    /** Saldo ficticio con el que arranca la tarjeta de cada cliente (se descuenta lo ya comprado). */
    public const CARD_INITIAL_BALANCE = '150.00';

    public const CARD_EXPIRY = '12/35';

    public const CARD_CVV = '123';

    /** Slug del negocio de demostración. */
    abstract protected function slug(): string;

    /** Seeder que crea el negocio, su catálogo y sus imágenes; se ejecuta antes que la operación. */
    abstract protected function catalogSeeder(): string;

    /** Prefijo ficticio de 14 dígitos; los dos últimos identifican al cliente (10 en adelante). */
    abstract protected function cardPrefix(): string;

    /** Semilla de los identificadores de pedidos y pagos, para que sean estables entre ejecuciones. */
    abstract protected function uuidSeed(): string;

    /** @return array{dispatchers: list<array{string, string}>, couriers: list<array{string, string}>, inactiveCourier: array{string, string}} */
    abstract protected function staffProfiles(): array;

    /** @return array<string, array<string, mixed>> */
    abstract protected function customerProfiles(): array;

    /**
     * Pedidos en todas las etapas. `when` indica hace cuántos días y a qué hora (hora de Ecuador) o hace
     * cuántos minutos se hizo el pedido.
     *
     * @return list<array<string, mixed>>
     */
    abstract protected function orderSpecs(): array;

    /**
     * Clientes que solo tienen productos en el carrito, sin haber confirmado un pedido.
     *
     * @return array<string, array<string, int>>
     */
    abstract protected function basketSpecs(): array;

    public function run(): void
    {
        if (! app()->environment('local', 'testing') && ! config('platform.demo_data')) {
            throw new RuntimeException('Los datos de demostración solo se cargan en local, testing o con DEMO_DATA=true.');
        }

        $this->call($this->catalogSeeder());

        $tenant = Tenant::where('slug', $this->slug())->firstOrFail();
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
        $profiles = $this->staffProfiles();

        $dispatchers = [];
        foreach ($profiles['dispatchers'] as [$name, $email]) {
            $dispatchers[] = $this->account($tenant, 'dispatcher', $name, $email, self::DISPATCHER_PASSWORD, $since);
        }

        $couriers = [];
        foreach ($profiles['couriers'] as [$name, $email]) {
            $couriers[] = $this->account($tenant, 'delivery', $name, $email, self::COURIER_PASSWORD, $since);
        }
        // Una cuenta de repartidor desactivada, para comprobar que no se puede asignar.
        [$name, $email] = $profiles['inactiveCourier'];
        $this->account($tenant, 'delivery', $name, $email, self::COURIER_PASSWORD, $since, false);

        return ['dispatchers' => $dispatchers, 'couriers' => $couriers];
    }

    /** @return array<string, array{user: User, card: DemoCard, number: string, profile: array<string, mixed>}> */
    private function customers(Tenant $tenant): array
    {
        $customers = [];
        $position = 0;
        foreach ($this->customerProfiles() as $key => $profile) {
            $user = $this->account($tenant, 'customer', $profile['name'], $profile['email'], self::CUSTOMER_PASSWORD, now()->subDays(20 - $position));
            $number = $this->cardPrefix().str_pad((string) (10 + $position), 2, '0', STR_PAD_LEFT);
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
        return Uuid::uuid5(Uuid::NAMESPACE_DNS, $this->uuidSeed().':'.$purpose.':'.$position)->toString();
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
}
