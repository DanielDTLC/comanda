<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\BusinessException;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Console\Command;

class ExpireOrders extends Command
{
    protected $signature = 'orders:expire';

    protected $description = 'Cancela los pedidos con tarjeta que no se pagaron a tiempo y devuelve su stock';

    public function handle(OrderService $orders): int
    {
        $count = 0;
        Order::query()->where('status', OrderStatus::Pending)->where('payment_status', PaymentStatus::Pending)
            ->where('expires_at', '<', now())
            ->eachById(function (Order $order) use ($orders, &$count) {
                try {
                    // Dentro se relee con bloqueo: si justo entro el pago, queda como reembolso pendiente.
                    $orders->transition($order, OrderStatus::Cancelled, null, 'Tiempo de pago agotado');
                    $count++;
                } catch (BusinessException) {
                    // Otro proceso ya lo cambio de estado.
                }
            });

        $this->info("Pedidos expirados: {$count}");

        return self::SUCCESS;
    }
}
