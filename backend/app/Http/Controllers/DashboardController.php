<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

/** Resumen de ventas, pedidos, catálogo y equipo del negocio; solo lo consulta su administrador. */
class DashboardController extends Controller
{
    /** Solo los pedidos pagados cuentan como venta. */
    public function __invoke(): JsonResponse
    {
        $timezone = config('business.timezone');
        $now = Carbon::now($timezone);
        $today = $now->copy()->startOfDay();
        $month = $now->copy()->startOfMonth();
        $paid = fn () => Order::query()->where('payment_status', 'paid');

        $byStatus = $paid()->selectRaw('fulfillment_status, count(*) as total')
            ->groupBy('fulfillment_status')->pluck('total', 'fulfillment_status');
        $roles = User::query()->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role');

        return response()->json(['data' => [
            'generated_at' => $now->toIso8601String(),
            'currency' => 'USD',
            'revenue' => [
                'total' => $this->money($paid()->sum('total')),
                'today' => $this->money($paid()->where('created_at', '>=', $today)->sum('total')),
                'month' => $this->money($paid()->where('created_at', '>=', $month)->sum('total')),
            ],
            'orders' => [
                'total' => (int) $byStatus->sum(),
                'today' => $paid()->where('created_at', '>=', $today)->count(),
                'by_status' => [
                    'preparing' => (int) ($byStatus['preparing'] ?? 0),
                    'on_way' => (int) ($byStatus['on_way'] ?? 0),
                    'delivered' => (int) ($byStatus['delivered'] ?? 0),
                ],
            ],
            'catalog' => [
                'products' => Product::query()->count(),
                'active_products' => Product::query()->where('is_active', true)->count(),
                'unavailable_products' => Product::query()->where('is_active', true)->where('is_available', false)->count(),
                'categories' => Category::query()->count(),
                'active_categories' => Category::query()->where('is_active', true)->count(),
            ],
            'team' => [
                'admin' => (int) ($roles['admin'] ?? 0),
                'dispatcher' => (int) ($roles['dispatcher'] ?? 0),
                'delivery' => (int) ($roles['delivery'] ?? 0),
                'customers' => (int) ($roles['customer'] ?? 0),
            ],
            'sales_last_7_days' => $this->lastSevenDays($paid(), $today, $timezone),
            'top_products' => OrderItem::query()
                ->whereHas('order', fn ($query) => $query->where('payment_status', 'paid'))
                ->selectRaw('product_id, max(product_name) as name, sum(quantity) as units, sum(quantity * unit_price) as revenue')
                ->groupBy('product_id')->orderByDesc('units')->orderBy('product_id')->limit(5)->get()
                ->map(fn (OrderItem $item): array => [
                    'product_id' => $item->product_id, 'name' => $item->name,
                    'units' => (int) $item->units, 'revenue' => $this->money($item->revenue),
                ])->all(),
            'recent_orders' => $paid()->latest('id')->limit(6)->get()
                ->map(fn (Order $order): array => [
                    'id' => $order->id, 'customer_name' => $order->billing_name, 'total' => $this->money($order->total),
                    'fulfillment_status' => $order->fulfillment_status, 'created_at' => $order->created_at->toIso8601String(),
                ])->all(),
        ]])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Ventas por día de la semana en la zona horaria del negocio, incluidos los días sin ventas.
     *
     * @return list<array{date: string, orders: int, total: string}>
     */
    private function lastSevenDays($query, Carbon $today, string $timezone): array
    {
        $from = $today->copy()->subDays(6);
        $days = collect(range(0, 6))->mapWithKeys(fn (int $offset): array => [
            $from->copy()->addDays($offset)->toDateString() => ['orders' => 0, 'cents' => 0],
        ]);

        // Agrupa en PostgreSQL por día local del negocio (created_at es timestamptz: una sola conversión de zona); no trae los pedidos a PHP.
        $rows = $query->where('created_at', '>=', $from)
            ->selectRaw('(created_at at time zone ?)::date as day, count(*) as orders, sum(total) as total', [$timezone])
            ->groupBy('day')->get();

        foreach ($rows as $row) {
            $date = (string) $row->day;
            if ($days->has($date)) {
                $days[$date] = ['orders' => (int) $row->orders, 'cents' => (int) round((float) $row->total * 100)];
            }
        }

        return $days->map(fn (array $day, string $date): array => [
            'date' => $date, 'orders' => $day['orders'], 'total' => $this->money($day['cents'] / 100),
        ])->values()->all();
    }

    private function money(mixed $amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }
}
