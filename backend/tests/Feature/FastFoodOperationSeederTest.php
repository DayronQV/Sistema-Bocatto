<?php

namespace Tests\Feature;

use App\Jobs\GenerateInvoice;
use App\Models\DemoCard;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\PaymentAttempt;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CartSummary;
use App\Tenancy\TenantContext;
use Database\Seeders\FastFoodOperationSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TenantTestCase;

class FastFoodOperationSeederTest extends TenantTestCase
{
    private Tenant $fastFood;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShoppingTables();
        Storage::fake('local');
        // Los comprobantes los genera la cola: aquí solo se comprueba que se encolan, sin renderizar 26 PDF por prueba.
        Queue::fake();
        $this->seed(FastFoodOperationSeeder::class);
        $this->fastFood = Tenant::where('slug', 'fast-food')->firstOrFail();
    }

    private function inFastFood(callable $callback): mixed
    {
        return app(TenantContext::class)->run($this->fastFood, $callback);
    }

    /** Los clientes entran por la tienda; el personal, por el acceso central de la plataforma. */
    private function login(array &$session, string $email, string $password, bool $customer = false): void
    {
        $this->attemptLogin($session, $email, $password, $customer)->assertOk();
    }

    private function attemptLogin(array &$session, string $email, string $password, bool $customer): TestResponse
    {
        return $customer
            ? $this->requestTo($session, $this->fastFood, 'POST', '/api/auth/login', ['email' => $email, 'password' => $password])
            : $this->requestToCentral($session, 'POST', '/api/auth/login', ['email' => $email, 'password' => $password, 'business_slug' => 'fast-food']);
    }

    public function test_it_creates_staff_and_customers_with_realistic_accounts(): void
    {
        $this->inFastFood(function (): void {
            $this->assertSame(1, User::where('role', 'admin')->count());
            $this->assertSame(2, User::where('role', 'dispatcher')->count());
            $this->assertSame(4, User::where('role', 'delivery')->where('is_active', true)->count());
            $this->assertSame(1, User::where('role', 'delivery')->where('is_active', false)->count());
            $this->assertSame(10, User::where('role', 'customer')->count());

            // Nombres y correos de personas, no marcadores como «persona1@example.com».
            User::whereIn('role', ['dispatcher', 'delivery', 'customer'])->get()->each(function (User $user): void {
                $this->assertDoesNotMatchRegularExpression('/example|test|prueba|\d/i', $user->email);
                $this->assertGreaterThanOrEqual(2, count(explode(' ', $user->name)));
            });
            $this->assertSame(10, DemoCard::where('holder_name', '!=', 'CLIENTE DE PRUEBA')->count());
        });
    }

    public function test_orders_cover_every_stage_of_the_flow(): void
    {
        $this->inFastFood(function (): void {
            $this->assertSame(29, Order::count());
            $this->assertSame(14, Order::where('fulfillment_status', 'delivered')->count());
            $this->assertSame(6, Order::where('fulfillment_status', 'on_way')->count());
            $this->assertSame(6, Order::where('fulfillment_status', 'preparing')->count());
            $this->assertSame(2, Order::where('payment_status', 'pending')->count());
            $this->assertSame(1, Order::where('payment_status', 'failed')->count());
            $this->assertSame(10, Order::pluck('customer_id')->unique()->count());
        });
    }

    public function test_every_order_is_consistent_with_its_payment_history_and_courier(): void
    {
        $this->inFastFood(function (): void {
            Order::with('items', 'statusHistory', 'paymentAttempts', 'customer')->get()->each(function (Order $order): void {
                $this->assertSame(
                    CartSummary::cents($order->total),
                    $order->items->sum(fn ($item) => CartSummary::cents($item->unit_price) * $item->quantity),
                    'El total del pedido '.$order->id.' no coincide con sus productos.'
                );
                $this->assertSame('customer', $order->customer->role);
                $this->assertTrue($order->created_at->isPast());

                if ($order->payment_status !== 'paid') {
                    $this->assertNull($order->fulfillment_status);
                    $this->assertNull($order->delivery_id);
                    $this->assertCount(0, $order->statusHistory);
                    $this->assertSame(0, $order->paymentAttempts->where('outcome', 'approved')->count());

                    return;
                }

                $this->assertSame(1, $order->paymentAttempts->where('outcome', 'approved')->count());
                $path = $order->statusHistory->pluck('to_status')->all();
                $this->assertSame(
                    ['preparing' => ['preparing'], 'on_way' => ['preparing', 'on_way'], 'delivered' => ['preparing', 'on_way', 'delivered']][$order->fulfillment_status],
                    $path
                );
                $this->assertSame($order->customer_id, $order->statusHistory[0]->actor_id);

                if ($order->fulfillment_status === 'preparing') {
                    $this->assertNull($order->delivery_id);

                    return;
                }

                // Lo despacha el personal de atención y lo entrega el repartidor asignado.
                $this->assertContains(User::find($order->statusHistory[1]->actor_id)->role, ['admin', 'dispatcher']);
                $this->assertSame('delivery', User::find($order->delivery_id)->role);
                $this->assertTrue(User::find($order->delivery_id)->is_active);
                if ($order->fulfillment_status === 'delivered') {
                    $this->assertSame($order->delivery_id, $order->statusHistory[2]->actor_id);
                }
                // Las horas avanzan en el orden del flujo.
                $times = $order->statusHistory->pluck('created_at');
                $this->assertTrue($times->every(fn ($time, $index) => $index === 0 || $time->greaterThan($times[$index - 1])));
                $this->assertTrue($times->last()->isPast());
            });
            $this->assertSame(28, PaymentAttempt::count());
        });
    }

    public function test_card_balances_reflect_what_each_customer_already_bought(): void
    {
        $this->inFastFood(function (): void {
            $approved = PaymentAttempt::where('outcome', 'approved')->get()->groupBy('demo_card_id');
            DemoCard::where('holder_name', '!=', 'CLIENTE DE PRUEBA')->get()->each(function (DemoCard $card) use ($approved): void {
                $spent = $approved->get($card->id, collect())->sum(fn (PaymentAttempt $attempt) => CartSummary::cents($attempt->amount));
                $this->assertSame(15000 - $spent, CartSummary::cents($card->balance));
                $this->assertGreaterThan(0, CartSummary::cents($card->balance));
            });
        });
    }

    public function test_the_seeded_people_can_log_in_with_the_documented_passwords(): void
    {
        foreach ([
            ['mateo.andrade@gmail.com', FastFoodOperationSeeder::CUSTOMER_PASSWORD, 'customer'],
            ['andrea.pazmino@gmail.com', FastFoodOperationSeeder::DISPATCHER_PASSWORD, 'dispatcher'],
            ['diego.armijos@gmail.com', FastFoodOperationSeeder::COURIER_PASSWORD, 'delivery'],
        ] as [$email, $password, $role]) {
            $session = [];
            $this->attemptLogin($session, $email, $password, $role === 'customer')
                ->assertOk()->assertJsonPath('data.role', $role);
        }

        // La tienda es solo para clientes: el personal debe usar el acceso central.
        $store = [];
        $this->requestTo($store, $this->fastFood, 'POST', '/api/auth/login', ['email' => 'andrea.pazmino@gmail.com', 'password' => FastFoodOperationSeeder::DISPATCHER_PASSWORD])
            ->assertUnprocessable()->assertJsonValidationErrors(['role']);

        $inactive = [];
        $this->attemptLogin($inactive, 'ricardo.salazar@gmail.com', FastFoodOperationSeeder::COURIER_PASSWORD, false)->assertUnprocessable();
    }

    public function test_each_role_sees_its_part_of_the_flow(): void
    {
        $dispatcher = [];
        $this->login($dispatcher, 'andrea.pazmino@gmail.com', FastFoodOperationSeeder::DISPATCHER_PASSWORD);
        $this->requestTo($dispatcher, $this->fastFood, 'GET', '/api/fulfillment/orders')->assertOk()
            ->assertJsonPath('stats.total', 26)->assertJsonPath('stats.preparing', 6)
            ->assertJsonPath('stats.on_way', 6)->assertJsonPath('stats.delivered', 14);
        $this->requestTo($dispatcher, $this->fastFood, 'GET', '/api/fulfillment/couriers')->assertOk()->assertJsonCount(4, 'data');

        // Un repartidor ve solo lo que le asignaron: Diego tiene 4 entregados y 2 en camino.
        $courier = [];
        $this->login($courier, 'diego.armijos@gmail.com', FastFoodOperationSeeder::COURIER_PASSWORD);
        $this->requestTo($courier, $this->fastFood, 'GET', '/api/delivery/orders')->assertOk()
            ->assertJsonPath('stats.on_way', 2)->assertJsonPath('stats.delivered', 4)->assertJsonPath('stats.total', 6);

        $customer = [];
        $this->login($customer, 'mateo.andrade@gmail.com', FastFoodOperationSeeder::CUSTOMER_PASSWORD, true);
        $this->requestTo($customer, $this->fastFood, 'GET', '/api/orders')->assertOk()->assertJsonCount(4, 'data');

        $admin = [];
        $this->login($admin, 'fastfood@gmail.com', 'fastfood123');
        $dashboard = $this->requestTo($admin, $this->fastFood, 'GET', '/api/admin/dashboard')->assertOk()
            ->assertJsonPath('data.orders.total', 26)->assertJsonPath('data.team.customers', 10)
            ->assertJsonPath('data.team.dispatcher', 2)->assertJsonPath('data.team.delivery', 5);
        $this->assertGreaterThan(0, (float) $dashboard->json('data.revenue.total'));
    }

    public function test_the_seeded_flow_can_continue_from_the_application(): void
    {
        // El cliente paga el pedido pendiente con la tarjeta que le sembramos.
        $customer = [];
        $this->login($customer, 'santiago.benalcazar@gmail.com', FastFoodOperationSeeder::CUSTOMER_PASSWORD, true);
        $pending = $this->inFastFood(fn (): int => Order::where('payment_status', 'pending')->where('billing_email', 'santiago.benalcazar@gmail.com')->firstOrFail()->id);
        $this->requestTo($customer, $this->fastFood, 'GET', '/api/cart')->assertOk();
        $this->requestTo($customer, $this->fastFood, 'POST', '/api/orders/'.$pending.'/payments', [
            'request_key' => (string) Str::uuid(), 'card_number' => '9100000000000016',
            'holder_name' => 'SANTIAGO BENALCAZAR RUEDA', 'expiry' => FastFoodOperationSeeder::CARD_EXPIRY, 'cvv' => FastFoodOperationSeeder::CARD_CVV,
        ])->assertCreated()->assertJsonPath('data.order.fulfillment_status', 'preparing');

        // El despachador envía un pedido en preparación con un repartidor y este lo entrega.
        $dispatcher = [];
        $this->login($dispatcher, 'fernando.guevara@hotmail.com', FastFoodOperationSeeder::DISPATCHER_PASSWORD);
        $order = $this->inFastFood(fn (): int => Order::where('fulfillment_status', 'preparing')->orderBy('id')->firstOrFail()->id);
        $courier = $this->inFastFood(fn (): User => User::where('email', 'kevin.troya@outlook.com')->firstOrFail());
        $this->requestTo($dispatcher, $this->fastFood, 'POST', '/api/fulfillment/orders/'.$order.'/status', ['to_status' => 'on_way', 'delivery_id' => $courier->id])
            ->assertOk()->assertJsonPath('data.fulfillment_status', 'on_way');

        $session = [];
        $this->login($session, 'kevin.troya@outlook.com', FastFoodOperationSeeder::COURIER_PASSWORD);
        $this->requestTo($session, $this->fastFood, 'POST', '/api/delivery/orders/'.$order.'/delivered')
            ->assertOk()->assertJsonPath('data.fulfillment_status', 'delivered');

        $this->inFastFood(function () use ($order): void {
            $this->assertSame(3, OrderStatusHistory::where('order_id', $order)->count());
        });
    }

    public function test_only_paid_orders_get_an_invoice_job_that_produces_the_pdf(): void
    {
        $paid = $this->inFastFood(fn (): array => Order::where('payment_status', 'paid')->pluck('id')->all());

        Queue::assertPushed(GenerateInvoice::class, 26);
        foreach ($paid as $orderId) {
            Queue::assertPushed(GenerateInvoice::class, fn (GenerateInvoice $job): bool => $job->orderId === $orderId && $job->tenantId === $this->fastFood->id);
        }

        app()->call([new GenerateInvoice($paid[0], $this->fastFood->id), 'handle']);
        $this->inFastFood(function () use ($paid): void {
            $order = Order::findOrFail($paid[0]);
            $this->assertSame('F-'.str_pad((string) $order->id, 8, '0', STR_PAD_LEFT), $order->invoice_number);
            Storage::disk('local')->assertExists($order->invoice_path);
        });
    }

    public function test_running_it_twice_does_not_duplicate_anything(): void
    {
        $this->seed(FastFoodOperationSeeder::class);

        $this->inFastFood(function (): void {
            $this->assertSame(29, Order::count());
            $this->assertSame(17, User::whereIn('role', ['dispatcher', 'delivery', 'customer'])->count());
            $this->assertSame(10 + 10, DemoCard::count());
            $this->assertSame(28, PaymentAttempt::count());
        });
    }

    public function test_it_refuses_to_run_outside_local_and_testing(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->expectExceptionMessage('solo se cargan en local o testing');
        app(FastFoodOperationSeeder::class)->run();
    }
}
