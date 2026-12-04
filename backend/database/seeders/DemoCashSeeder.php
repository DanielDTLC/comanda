<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Models\BranchProduct;
use App\Models\CashClose;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Cierres de caja de días anteriores, cada uno con sus pedidos cobrados en efectivo.
 * Sirve con la base recién creada y con una que ya tiene datos: no toca cobros ni existencias de otros pedidos.
 */
class DemoCashSeeder extends Seeder
{
    /** Días atrás, diferencia al contar (centavos), observación, pedidos [posición del producto => cantidad] */
    private const DAYS = [
        [16, 0, null, [[0 => 2, 4 => 2], [2 => 1, 5 => 1]]],
        [15, -150, 'Se dio mal un vuelto', [[3 => 1, 4 => 1], [1 => 2], [0 => 1, 5 => 1]]],
        [14, 0, 'Turno de la tarde', [[2 => 2, 4 => 2], [0 => 1, 4 => 1]]],
        [13, 25, null, [[1 => 1, 5 => 1], [3 => 2]]],
        [12, 0, null, [[0 => 3, 4 => 3], [2 => 1], [1 => 1, 4 => 1]]],
        [11, -500, 'Falta un billete de $5, se revisa con el turno', [[3 => 1, 5 => 2], [0 => 2]]],
        [10, 0, null, [[2 => 1, 4 => 1], [1 => 2, 5 => 2]]],
        [9, 100, 'Un cliente no quiso el cambio', [[0 => 2, 4 => 1], [3 => 1]]],
        [8, 0, 'Turno de la noche', [[1 => 1, 4 => 2], [2 => 2], [0 => 1, 5 => 1]]],
    ];

    /** Minutos que tarda cada paso */
    private const STEPS = ['CONFIRMED' => 2, 'PREPARING' => 4, 'READY' => 15, 'DELIVERED' => 6];

    public function run(OrderService $orders): void
    {
        $customer = User::where('email', 'cliente@demo.test')->first();
        $admin = User::where('email', 'admin@demo.test')->first();
        $cashier = User::where('email', 'caja@demo.test')->first();

        // Solo datos de prueba: nunca en producción ni con facturas que lleguen al SRI, y una sola vez.
        if (! $customer || ! $admin || ! $cashier || app()->isProduction() || config('services.sri.mode') !== 'demo'
            || Order::where('customer_id', $customer->id)->where('idempotency_key', 'like', 'demo-caja-%')->exists()) {
            return;
        }

        // Son pedidos de hace días: se factura aquí mismo y sin avisar a nadie.
        $before = ['queue.default' => config('queue.default'), 'services.notifications.channels' => config('services.notifications.channels')];
        config(['queue.default' => 'sync', 'services.notifications.channels' => []]);
        try {
            DB::transaction(function () use ($orders, $customer, $admin, $cashier) {
                foreach (self::DAYS as [$daysAgo, $difference, $notes, $carts]) {
                    $this->day($orders, $customer, $admin, $cashier, $daysAgo, $difference, $notes, $carts);
                }
            });
        } finally {
            Carbon::setTestNow();
            config($before);
        }
    }

    private function day(OrderService $orders, User $customer, User $admin, User $cashier, int $daysAgo, int $difference, ?string $notes, array $carts): void
    {
        $opening = Carbon::now(config('delivery.timezone'))->subDays($daysAgo)->setTime(17, 12)->utc();
        $products = Product::where('is_active', true)->orderBy('id')
            ->whereIn('id', BranchProduct::where(['branch_id' => $cashier->branch_id, 'is_available' => true])->select('product_id'))->pluck('id');
        $ids = [];

        foreach ($carts as $n => $cart) {
            Carbon::setTestNow($clock = $opening->copy()->addMinutes($n * 47));
            $items = [];
            foreach ($cart as $i => $quantity) {
                $id = $products[$i % $products->count()]; // la carta pudo cambiar
                $items[] = ['product_id' => $id, 'quantity' => $quantity];
                $this->restock($cashier->branch_id, $id, $quantity, $admin);
            }
            [$order] = $orders->place($customer, [
                'branch_id' => $cashier->branch_id, 'type' => 'PICKUP', 'payment_method' => 'CASH', 'address_id' => null, 'items' => $items,
            ], "demo-caja-{$daysAgo}-{$n}");

            foreach (self::STEPS as $status => $minutes) {
                Carbon::setTestNow($clock = $clock->copy()->addMinutes($minutes));
                $order = $orders->transition($order, OrderStatus::from($status), $status === 'DELIVERED' ? $cashier : $admin);
            }
            $ids[] = $order->id;
        }

        Carbon::setTestNow($opening->copy()->setTimezone(config('delivery.timezone'))->setTime(22, 5 + $daysAgo)->utc());
        $expected = (int) Payment::whereIn('order_id', $ids)->sum('amount_cents');
        $close = CashClose::create([
            'branch_id' => $cashier->branch_id, 'user_id' => $cashier->id, 'notes' => $notes,
            'counted_cents' => $expected + $difference, 'expected_cents' => $expected, 'difference_cents' => $difference,
        ]);
        Payment::whereIn('order_id', $ids)->update(['cash_close_id' => $close->id]);
        Carbon::setTestNow();
    }

    /** Repone lo que el pedido va a descontar, para no cambiar las existencias actuales. */
    private function restock(int $branchId, int $productId, int $quantity, User $admin): void
    {
        BranchProduct::where(['branch_id' => $branchId, 'product_id' => $productId])->increment('stock', $quantity);
        StockMovement::insert([
            'branch_id' => $branchId, 'product_id' => $productId, 'user_id' => $admin->id,
            'quantity' => $quantity, 'reason' => 'Compra a proveedor', 'created_at' => now(),
        ]);
    }
}
