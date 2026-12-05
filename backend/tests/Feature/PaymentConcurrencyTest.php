<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\DemoCard;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PaymentConcurrencyTest extends TestCase
{
    /** Dos procesos usan conexiones reales al mismo esquema temporal, sin tocar datos de desarrollo. */
    #[TestWith([true])]
    #[TestWith([false])]
    public function test_simultaneous_payments_preserve_one_charge_and_nonnegative_balance(bool $sameOrder): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('La concurrencia de pagos requiere PostgreSQL.');
        }
        $schema = 'payment_race_'.Str::lower(Str::random(12));
        $originalPath = DB::selectOne('SHOW search_path')->search_path;
        DB::statement('CREATE SCHEMA "'.$schema.'"');
        try {
            DB::statement('SET search_path TO "'.$schema.'"');
            foreach (glob(database_path('migrations/*.php')) as $path) {
                (require $path)->up();
            }
            $tenant = Tenant::factory()->create(['slug' => 'race']);
            $orders = app(TenantContext::class)->run($tenant, function () use ($sameOrder): array {
                $product = Product::factory()->create(['price' => '17.00']);
                DemoCard::factory()->create(['number_digest' => DemoCard::digest('9000000000000001'), 'balance' => '17.00']);
                $orders = [];
                for ($index = 0; $index < ($sameOrder ? 1 : 2); $index++) {
                    $customer = User::factory()->create(['role' => 'customer']);
                    $cart = Cart::factory()->create(['user_id' => $customer->id, 'guest_token_hash' => null]);
                    CartItem::factory()->create(['cart_id' => $cart->id, 'product_id' => $product->id, 'quantity' => 1]);
                    $order = Order::factory()->create(['customer_id' => $customer->id, 'cart_id' => $cart->id, 'total' => '17.00']);
                    OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'unit_price' => '17.00', 'quantity' => 1]);
                    $orders[] = ['order' => $order->id, 'customer' => $customer->id];
                }

                return $sameOrder ? [$orders[0], $orders[0]] : $orders;
            });
            $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
config(['database.default' => 'pgsql', 'database.connections.pgsql' => $input['connection']]);
Illuminate\Support\Facades\DB::purge('pgsql');
try {
    $result = app(App\Tenancy\TenantContext::class)->run(App\Models\Tenant::findOrFail($input['tenant']), function () use ($input) {
        $user = App\Models\User::findOrFail($input['customer']);
        $session = new Illuminate\Session\Store('race', new Illuminate\Session\ArraySessionHandler(120));
        $session->start();
        $session->put('auth_version', $user->auth_version);
        $request = Illuminate\Http\Request::create('/', 'POST');
        $request->setLaravelSession($session);
        $request->setUserResolver(fn () => $user);
        while (microtime(true) < $input['start_at']) { usleep(1000); }
        return app(App\Services\DemoPayments::class)->pay($request, $input['order'], [
            'request_key' => $input['key'], 'card_number' => '9000000000000001',
            'holder_name' => 'CLIENTE DE PRUEBA', 'expiry' => '12/35', 'cvv' => '123',
        ]);
    });
    echo json_encode(['outcome' => $result['attempt']->outcome]);
} catch (Throwable $exception) {
    echo json_encode(['error' => get_class($exception)]);
    exit(1);
}
PHP;
            $connection = DB::connection()->getConfig();
            $connection['search_path'] = $schema;
            $startAt = microtime(true) + 2;
            $processes = [];
            foreach ($orders as $order) {
                $process = new Process([PHP_BINARY, '-r', $script], base_path());
                $process->setInput(json_encode($order + ['connection' => $connection, 'tenant' => $tenant->id, 'key' => Str::uuid()->toString(), 'start_at' => $startAt], JSON_THROW_ON_ERROR));
                $process->setTimeout(20);
                $process->start();
                $processes[] = $process;
            }
            $outcomes = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
                $outcomes[] = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR)['outcome'];
            }
            sort($outcomes);
            $this->assertSame($sameOrder ? ['approved', 'approved'] : ['approved', 'declined'], $outcomes);
            $this->assertSame('0.00', DB::table('demo_cards')->value('balance'));
            $this->assertSame(1, DB::table('payment_attempts')->where('outcome', 'approved')->count());
            $this->assertSame($sameOrder ? 1 : 2, DB::table('payment_attempts')->count());
            $this->assertSame(1, DB::table('order_status_history')->count());
        } finally {
            DB::statement('SET search_path TO '.$originalPath);
            DB::statement('DROP SCHEMA "'.$schema.'" CASCADE');
        }
    }
}
