<?php

namespace Tests\Feature;

use App\Jobs\GenerateInvoice;
use App\Models\Category;
use App\Models\DemoCard;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CartSummary;
use App\Tenancy\TenantContext;
use Database\Seeders\BurgerCityOperationSeeder;
use Database\Seeders\FastFoodOperationSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TenantTestCase;

class BurgerCityOperationSeederTest extends TenantTestCase
{
    private Tenant $burger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createShoppingTables();
        Storage::fake('local');
        Queue::fake();
    }

    private function seedBurgerCity(): void
    {
        $this->seed(BurgerCityOperationSeeder::class);
        $this->burger = Tenant::where('slug', 'burger-city')->firstOrFail();
    }

    private function inBurgerCity(callable $callback): mixed
    {
        return app(TenantContext::class)->run($this->burger, $callback);
    }

    public function test_it_creates_the_business_with_the_same_menu_and_images_as_fast_food(): void
    {
        $this->seed(FastFoodOperationSeeder::class);
        $this->seedBurgerCity();
        $fastFood = Tenant::where('slug', 'fast-food')->firstOrFail();

        $menu = fn (Tenant $tenant): array => app(TenantContext::class)->run($tenant, fn (): array => Product::with('category')->orderBy('id')->get()
            ->map(fn (Product $product): array => [$product->category->name, str_replace(['Burger City', 'Fast Food'], '*', $product->name), $product->price, $product->description])->all());

        $this->assertCount(8, $menu($this->burger));
        $this->assertSame($menu($fastFood), $menu($this->burger));

        $this->inBurgerCity(function (): void {
            $this->assertSame(4, Category::count());
            $this->assertNotNull(Product::where('name', 'Doble Burger City')->first());
            Product::all()->each(fn (Product $product) => Storage::disk('local')->assertExists($product->image_path));
        });
    }

    public function test_it_creates_staff_and_customers_without_touching_the_existing_administrator(): void
    {
        // Burger City ya existe con su administrador real: el seeder conserva su perfil y no crea otro.
        $existing = Tenant::factory()->create(['name' => 'Burger city', 'slug' => 'burger-city', 'logo_path' => 'tenant-logos/propio.jpg']);
        $admin = $this->createAccount($existing, ['role' => 'admin', 'email' => 'duena@example.com', 'name' => 'Dueña real']);

        $this->seedBurgerCity();

        $this->assertSame($existing->id, $this->burger->id);
        $this->assertSame('Burger city', $this->burger->name);
        $this->assertSame('tenant-logos/propio.jpg', $this->burger->logo_path);
        $this->inBurgerCity(function () use ($admin): void {
            $this->assertSame(1, User::where('role', 'admin')->count());
            $this->assertSame($admin->id, User::where('role', 'admin')->firstOrFail()->id);
            $this->assertSame(2, User::where('role', 'dispatcher')->count());
            $this->assertSame(3, User::where('role', 'delivery')->where('is_active', true)->count());
            $this->assertSame(1, User::where('role', 'delivery')->where('is_active', false)->count());
            $this->assertSame(8, User::where('role', 'customer')->count());
            $this->assertSame(8, DemoCard::where('holder_name', '!=', 'CLIENTE DE PRUEBA')->count());

            User::whereIn('role', ['dispatcher', 'delivery', 'customer'])->get()->each(function (User $user): void {
                $this->assertDoesNotMatchRegularExpression('/example|test|prueba|\d/i', $user->email);
                $this->assertGreaterThanOrEqual(2, count(explode(' ', $user->name)));
            });
        });
    }

    public function test_a_new_business_gets_a_demo_administrator(): void
    {
        $this->seedBurgerCity();

        $session = [];
        $this->requestToCentral($session, 'POST', '/api/auth/login', ['email' => 'burgercity@gmail.com', 'password' => 'burgercity123', 'business_slug' => 'burger-city'])
            ->assertOk()->assertJsonPath('data.role', 'admin');
    }

    public function test_orders_cover_every_stage_of_the_flow_and_stay_consistent(): void
    {
        $this->seedBurgerCity();

        $this->inBurgerCity(function (): void {
            $this->assertSame(24, Order::count());
            $this->assertSame(11, Order::where('fulfillment_status', 'delivered')->count());
            $this->assertSame(5, Order::where('fulfillment_status', 'on_way')->count());
            $this->assertSame(5, Order::where('fulfillment_status', 'preparing')->count());
            $this->assertSame(2, Order::where('payment_status', 'pending')->count());
            $this->assertSame(1, Order::where('payment_status', 'failed')->count());
            $this->assertSame(8, Order::pluck('customer_id')->unique()->count());
            $this->assertSame(21 + 2, PaymentAttempt::count());

            Order::with('items', 'statusHistory')->get()->each(function (Order $order): void {
                $this->assertSame(
                    CartSummary::cents($order->total),
                    $order->items->sum(fn ($item) => CartSummary::cents($item->unit_price) * $item->quantity),
                );
                $expected = ['preparing' => 1, 'on_way' => 2, 'delivered' => 3][$order->fulfillment_status] ?? 0;
                $this->assertCount($expected, $order->statusHistory);
                if (in_array($order->fulfillment_status, ['on_way', 'delivered'], true)) {
                    $courier = User::findOrFail($order->delivery_id);
                    $this->assertSame('delivery', $courier->role);
                    $this->assertTrue($courier->is_active);
                }
            });

            DemoCard::where('holder_name', '!=', 'CLIENTE DE PRUEBA')->get()->each(function (DemoCard $card): void {
                $this->assertGreaterThan(0, CartSummary::cents($card->balance));
                $this->assertLessThan(15000, CartSummary::cents($card->balance) + 1);
            });
        });

        Queue::assertPushed(GenerateInvoice::class, 21);
    }

    public function test_each_role_sees_only_burger_city_and_the_flow_continues(): void
    {
        $this->seed(FastFoodOperationSeeder::class);
        $this->seedBurgerCity();

        $dispatcher = [];
        $this->requestToCentral($dispatcher, 'POST', '/api/auth/login', ['email' => 'veronica.plaza@gmail.com', 'password' => BurgerCityOperationSeeder::DISPATCHER_PASSWORD, 'business_slug' => 'burger-city'])->assertOk();
        $this->requestTo($dispatcher, $this->burger, 'GET', '/api/despacho/pedidos')->assertOk()
            ->assertJsonPath('stats.total', 21)->assertJsonPath('stats.preparing', 5)
            ->assertJsonPath('stats.on_way', 5)->assertJsonPath('stats.delivered', 11);
        $this->requestTo($dispatcher, $this->burger, 'GET', '/api/despacho/repartidores')->assertOk()->assertJsonCount(3, 'data');

        // Un repartidor de Burger City no existe en Fast Food, ni sus pedidos se mezclan.
        $courier = [];
        $this->requestToCentral($courier, 'POST', '/api/auth/login', ['email' => 'jhon.alvarado@gmail.com', 'password' => BurgerCityOperationSeeder::COURIER_PASSWORD, 'business_slug' => 'burger-city'])->assertOk();
        $this->requestTo($courier, $this->burger, 'GET', '/api/reparto/pedidos')->assertOk()
            ->assertJsonPath('stats.on_way', 2)->assertJsonPath('stats.delivered', 4)->assertJsonPath('stats.total', 6);
        $fastFood = [];
        $this->requestToCentral($fastFood, 'POST', '/api/auth/login', ['email' => 'jhon.alvarado@gmail.com', 'password' => BurgerCityOperationSeeder::COURIER_PASSWORD, 'business_slug' => 'fast-food'])
            ->assertUnprocessable();

        // El cliente entra por la tienda de Burger City y paga su pedido pendiente con la tarjeta sembrada.
        $customer = [];
        $this->requestTo($customer, $this->burger, 'POST', '/api/auth/login', ['email' => 'fabricio.intriago@gmail.com', 'password' => BurgerCityOperationSeeder::CUSTOMER_PASSWORD])
            ->assertOk()->assertJsonPath('data.role', 'customer');
        $pending = $this->inBurgerCity(fn (): int => Order::where('payment_status', 'pending')->where('billing_email', 'fabricio.intriago@gmail.com')->firstOrFail()->id);
        $this->requestTo($customer, $this->burger, 'POST', '/api/pedidos/'.$pending.'/pagos', [
            'request_key' => (string) Str::uuid(), 'card_number' => '9200000000000013',
            'holder_name' => 'FABRICIO INTRIAGO SOLORZANO', 'expiry' => BurgerCityOperationSeeder::CARD_EXPIRY, 'cvv' => BurgerCityOperationSeeder::CARD_CVV,
        ])->assertCreated()->assertJsonPath('data.order.fulfillment_status', 'preparing');

        // El despachador envía un pedido en preparación con un repartidor y este lo entrega.
        $order = $this->inBurgerCity(fn (): int => Order::where('fulfillment_status', 'preparing')->orderBy('id')->firstOrFail()->id);
        $rider = $this->inBurgerCity(fn (): User => User::where('email', 'bryan.mite@outlook.com')->firstOrFail());
        $this->requestTo($dispatcher, $this->burger, 'PUT', '/api/despacho/pedidos/'.$order.'/estado', ['to_status' => 'on_way', 'delivery_id' => $rider->id])
            ->assertOk()->assertJsonPath('data.fulfillment_status', 'on_way');
        $session = [];
        $this->requestToCentral($session, 'POST', '/api/auth/login', ['email' => 'bryan.mite@outlook.com', 'password' => BurgerCityOperationSeeder::COURIER_PASSWORD, 'business_slug' => 'burger-city'])->assertOk();
        $this->requestTo($session, $this->burger, 'PUT', '/api/reparto/pedidos/'.$order.'/estado')
            ->assertOk()->assertJsonPath('data.fulfillment_status', 'delivered');
    }

    public function test_customers_can_create_an_account_in_the_store(): void
    {
        $this->seedBurgerCity();

        $session = [];
        $this->requestTo($session, $this->burger, 'POST', '/api/auth/register', [
            'name' => 'Rosa Zúñiga Tigrero', 'email' => 'rosa.zuniga@gmail.com',
            'password' => $this->password, 'password_confirmation' => $this->password,
        ])->assertCreated()->assertJsonPath('data.role', 'customer');
        $this->requestTo($session, $this->burger, 'GET', '/api/catalog/products')->assertOk()->assertJsonCount(8, 'data');
    }

    public function test_running_it_twice_does_not_duplicate_anything(): void
    {
        $this->seedBurgerCity();
        $this->seed(BurgerCityOperationSeeder::class);

        $this->inBurgerCity(function (): void {
            $this->assertSame(24, Order::count());
            $this->assertSame(8 + 2 + 4 + 1, User::count());
            $this->assertSame(10 + 8, DemoCard::count());
            $this->assertSame(8, Product::count());
        });
    }

    public function test_it_refuses_to_run_outside_local_and_testing(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->expectExceptionMessage('solo se cargan en local o testing');
        app(BurgerCityOperationSeeder::class)->run();
    }
}
