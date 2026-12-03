<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use App\Services\PaymentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/** Pedidos de ejemplo creados con los servicios reales, moviendo el reloj: totales, stock e historial cuadran. */
class DemoOrdersSeeder extends Seeder
{
    /** Estado final, minutos atras, tipo, pago, productos [posicion => cantidad] */
    private const ORDERS = [
        ['DELIVERED', 8640, 'DELIVERY', 'CASH', [0 => 2, 4 => 2]],
        ['DELIVERED', 7220, 'PICKUP', 'CASH', [2 => 1]],
        ['DELIVERED', 5760, 'DELIVERY', 'CARD', [3 => 2, 4 => 3]],
        ['DELIVERED', 4350, 'DELIVERY', 'TRANSFER', [0 => 1, 1 => 1, 5 => 2]],
        ['DELIVERED', 2880, 'DELIVERY', 'CASH', [0 => 3, 4 => 1]],
        ['DELIVERED', 1500, 'DELIVERY', 'CARD', [2 => 2, 4 => 2]],
        ['DELIVERED', 95, 'DELIVERY', 'CASH', [0 => 2, 5 => 1]],
        ['DELIVERED', 70, 'PICKUP', 'CASH', [3 => 1, 4 => 1]],
        ['ON_THE_WAY', 52, 'DELIVERY', 'CASH', [1 => 2, 4 => 2]],
        ['READY', 34, 'DELIVERY', 'CARD', [2 => 1, 3 => 1]],
        ['PREPARING', 21, 'DELIVERY', 'CASH', [0 => 2, 1 => 1, 4 => 3]],
        ['PREPARING', 17, 'PICKUP', 'CASH', [3 => 1]],
        ['CONFIRMED', 9, 'DELIVERY', 'CASH', [0 => 1, 5 => 1]],
        ['PENDING', 4, 'DELIVERY', 'CASH', [2 => 2, 4 => 1]],
        ['PENDING', 2, 'DELIVERY', 'TRANSFER', [1 => 1]],
    ];

    /** Minutos que tarda cada paso desde el anterior */
    private const STEPS = ['CONFIRMED' => 3, 'PREPARING' => 4, 'READY' => 14, 'ON_THE_WAY' => 5, 'DELIVERED' => 12];

    public function run(OrderService $orders, PaymentService $payments): void
    {
        $customer = User::where('email', 'cliente@demo.test')->sole();
        $admin = User::where('email', 'admin@demo.test')->sole();
        $driver = User::where('email', 'repartidor1@demo.test')->sole();
        $products = Product::orderBy('id')->pluck('id');

        foreach (self::ORDERS as $n => [$target, $minutesAgo, $type, $method, $items]) {
            Carbon::setTestNow($clock = Carbon::now()->subMinutes($minutesAgo));
            [$order] = $orders->place($customer, [
                'branch_id' => $driver->branch_id, 'type' => $type, 'payment_method' => $method,
                'address_id' => $type === 'DELIVERY' ? $customer->addresses()->value('id') : null,
                'items' => array_map(fn ($i, $qty) => ['product_id' => $products[$i], 'quantity' => $qty], array_keys($items), $items),
            ], "demo-pedido-{$n}");

            if ($target !== 'PENDING' && $method === 'CARD') {
                $payments->confirmCard($order->public_id, "DEMO-{$n}", $order->total_cents);
            } elseif ($target !== 'PENDING' && $method === 'TRANSFER') {
                $payments->confirmTransfer($order, $admin, "DEMO-{$n}");
            }
            $this->advance($orders, $order, $target, $clock, $admin, $driver);
            Carbon::setTestNow();
        }
    }

    private function advance(OrderService $orders, Order $order, string $target, Carbon $clock, User $admin, User $driver): void
    {
        foreach (self::STEPS as $status => $minutes) {
            if ($order->status->value === $target) {
                return;
            }
            if ($status === 'ON_THE_WAY') {
                if ($order->type === OrderType::Pickup) {
                    continue;
                }
                $order = $orders->assignDriver($order, $driver);
            }
            Carbon::setTestNow($clock = $clock->copy()->addMinutes($minutes));
            $order = $orders->transition($order, OrderStatus::from($status), $admin);
        }
    }
}
