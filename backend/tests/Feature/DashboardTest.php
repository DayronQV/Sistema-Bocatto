<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TenantTestCase;

class DashboardTest extends TenantTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
    }

    public function test_administrator_sees_the_summary_of_their_own_business(): void
    {
        $this->seedBusiness($this->business);
        $this->seedBusiness($this->other, 3);
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();

        $response = $this->requestTo($cookies, $this->business, 'GET', '/api/admin/dashboard')->assertOk();

        $response->assertJsonPath('data.revenue.total', '38.50')
            ->assertJsonPath('data.revenue.today', '25.00')
            ->assertJsonPath('data.orders.total', 3)
            ->assertJsonPath('data.orders.today', 2)
            ->assertJsonPath('data.orders.by_status', ['preparing' => 1, 'on_way' => 1, 'delivered' => 1])
            ->assertJsonPath('data.catalog.products', 3)
            ->assertJsonPath('data.catalog.active_products', 2)
            ->assertJsonPath('data.catalog.unavailable_products', 1)
            ->assertJsonPath('data.catalog.categories', 1)
            ->assertJsonPath('data.team.admin', 1)
            ->assertJsonPath('data.team.dispatcher', 1)
            ->assertJsonPath('data.team.customers', 3)
            ->assertJsonPath('data.top_products.0.name', 'Hamburguesa')
            ->assertJsonPath('data.top_products.0.units', 4)
            ->assertJsonPath('data.top_products.0.revenue', '34.00')
            ->assertJsonCount(3, 'data.recent_orders')
            ->assertJsonCount(7, 'data.sales_last_7_days');
        $this->assertSame('25.00', collect($response->json('data.sales_last_7_days'))->last()['total']);
        $this->assertSame(0, collect($response->json('data.sales_last_7_days'))->first()['orders']);
    }

    public function test_an_evening_sale_counts_on_the_local_day_of_the_business(): void
    {
        // 22:30 del 14 de junio en Guayaquil (UTC-5) ya es el 15 en UTC: la venta debe quedar en el día local.
        $this->travelTo(Carbon::parse('2026-06-15 03:30:00', 'UTC'));
        app(TenantContext::class)->run($this->business, fn () => Order::factory()->create([
            'payment_status' => 'paid', 'fulfillment_status' => 'preparing', 'total' => '12.00',
        ]));
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();

        $last = collect($this->requestTo($cookies, $this->business, 'GET', '/api/admin/dashboard')->assertOk()->json('data.sales_last_7_days'))->last();

        $this->assertSame(['date' => '2026-06-14', 'orders' => 1, 'total' => '12.00'], $last);
    }

    public function test_pending_orders_do_not_count_as_sales(): void
    {
        app(TenantContext::class)->run($this->business, fn () => Order::factory()->create(['total' => '99.00']));
        $cookies = [];
        $this->loginAs($cookies, $this->administrator)->assertOk();

        $this->requestTo($cookies, $this->business, 'GET', '/api/admin/dashboard')->assertOk()
            ->assertJsonPath('data.revenue.total', '0.00')->assertJsonPath('data.orders.total', 0)
            ->assertJsonPath('data.recent_orders', []);
    }

    public function test_administrator_reads_it_from_the_central_domain_too(): void
    {
        $this->seedBusiness($this->business);
        $cookies = [];
        $this->requestToCentral($cookies, 'POST', '/api/auth/login', [
            'email' => 'admin@example.com', 'password' => $this->password, 'business_slug' => 'negocio-demo',
        ])->assertOk();

        $this->requestToCentral($cookies, 'GET', '/api/admin/dashboard')->assertOk()
            ->assertJsonPath('data.orders.total', 3);
    }

    #[TestWith(['dispatcher'])]
    #[TestWith(['delivery'])]
    #[TestWith(['customer'])]
    public function test_other_roles_cannot_open_the_dashboard(string $role): void
    {
        $user = $this->createAccount($this->business, ['role' => $role, 'email' => $role.'@example.com']);
        $cookies = [];
        $this->loginAs($cookies, $user)->assertOk();

        $this->requestTo($cookies, $this->business, 'GET', '/api/admin/dashboard')->assertForbidden();
    }

    public function test_visitors_cannot_open_the_dashboard(): void
    {
        $cookies = [];
        $this->requestTo($cookies, $this->business, 'GET', '/api/admin/dashboard')->assertUnauthorized();
        $this->requestToCentral($cookies, 'GET', '/api/admin/dashboard')->assertUnauthorized();
    }

    /** Crea un equipo, un catálogo y pedidos pagados (dos de hoy y uno de hace tres días). */
    private function seedBusiness(Tenant $tenant, int $multiplier = 1): void
    {
        app(TenantContext::class)->run($tenant, function () use ($tenant, $multiplier): void {
            if ($tenant->is($this->business)) {
                $this->createAccount($tenant, ['role' => 'dispatcher', 'email' => 'despacho@example.com']);
            }
            $category = Category::factory()->create();
            $burger = Product::factory()->create(['category_id' => $category->id, 'name' => 'Hamburguesa']);
            Product::factory()->create(['category_id' => $category->id, 'is_available' => false]);
            Product::factory()->create(['category_id' => $category->id, 'is_active' => false]);

            foreach ([
                ['preparing', '8.50', 0, 1], ['on_way', '16.50', 0, 1], ['delivered', '13.50', 3, 2],
            ] as [$status, $total, $daysAgo, $units]) {
                $order = Order::factory()->create([
                    'payment_status' => 'paid', 'fulfillment_status' => $status, 'total' => (string) ($total * $multiplier),
                    'created_at' => now()->subDays($daysAgo),
                ]);
                OrderItem::factory()->create([
                    'order_id' => $order->id, 'product_id' => $burger->id, 'product_name' => 'Hamburguesa',
                    'unit_price' => '8.50', 'quantity' => $units * $multiplier,
                ]);
            }
        });
    }
}
