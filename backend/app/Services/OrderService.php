<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Exceptions\BusinessException;
use App\Jobs\SendOrderNotification;
use App\Models\BranchProduct;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderService
{
    public function __construct(private OrderPricing $pricing, private PaymentService $payments, private InvoiceService $invoices) {}

    /**
     * Crea el pedido. Repetir la misma peticion con la misma clave devuelve el pedido original (RN-02):
     * asi un reintento por red lenta no genera dos pedidos ni dos cobros.
     *
     * @return array{Order, bool} el pedido y si se creo en esta llamada
     */
    public function place(User $customer, array $data, string $key): array
    {
        $hash = hash('sha256', json_encode($data));

        if ($existing = $this->findByKey($customer, $key, $hash)) {
            return [$existing, false];
        }

        try {
            $order = DB::transaction(fn () => $this->create($customer, $data, $key, $hash), attempts: 3);
        } catch (UniqueConstraintViolationException|BusinessException $e) {
            // Dos peticiones iguales a la vez: la segunda pierde y responde con el pedido de la primera.
            $existing = $this->findByKey($customer, $key, $hash) ?? throw $e;

            return [$existing, false];
        }

        return [$order, true];
    }

    private function findByKey(User $customer, string $key, string $hash): ?Order
    {
        $order = Order::query()->where('customer_id', $customer->id)->where('idempotency_key', $key)->first();

        if ($order && ! hash_equals($order->request_hash, $hash)) {
            throw new BusinessException('IDEMPOTENCY_CONFLICT', 'Esa Idempotency-Key ya se usó con otro pedido', 409);
        }

        return $order;
    }

    private function create(User $customer, array $data, string $key, string $hash): Order
    {
        $quote = $this->pricing->calculate($customer, $data);
        $isCard = $data['payment_method'] === PaymentMethod::Card->value;

        if ($coupon = $quote['coupon']) {
            $used = Coupon::query()->whereKey($coupon->id)
                ->where(fn ($q) => $q->whereNull('max_uses')->orWhereColumn('used_count', '<', 'max_uses'))
                ->increment('used_count');
            if (! $used) {
                throw new BusinessException('COUPON_EXHAUSTED', 'El cupón ya alcanzó su límite de usos', 409);
            }
        }

        $quantities = $this->quantities($quote['items']);
        $this->takeStock($quote['branch']->id, $quantities, array_column($quote['items'], 'name', 'product_id'));

        $order = Order::create([
            'public_id' => (string) Str::ulid(),
            'customer_id' => $customer->id,
            'branch_id' => $quote['branch']->id,
            'coupon_id' => $coupon?->id,
            'type' => $data['type'],
            'status' => OrderStatus::Pending,
            'payment_method' => $data['payment_method'],
            'payment_status' => PaymentStatus::Pending,
            'delivery_address' => $quote['address'],
            'billing' => $data['billing'] ?? null,
            'notes' => $data['notes'] ?? null,
            'idempotency_key' => $key,
            'request_hash' => $hash,
            'expires_at' => $isCard ? now()->addMinutes(config('delivery.payment_window_minutes')) : null,
        ] + $quote['totals']);

        $order->items()->createMany($quote['items']);
        $this->logStock($order, $quantities, -1, 'Venta', $customer);
        $this->recordStatus($order, null, $customer, null);

        return $order;
    }

    /** Avanza el pedido en la maquina de estados. $actor null = el propio sistema. */
    public function transition(Order $order, OrderStatus $to, ?User $actor, ?string $reason = null): Order
    {
        return DB::transaction(function () use ($order, $to, $actor, $reason) {
            // Se bloquea y relee: otra caja o la pasarela pudo cambiarlo hace un instante.
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $from = $order->status;

            $this->guardTransition($order, $to, $actor);

            if (in_array($to, [OrderStatus::Cancelled, OrderStatus::Rejected], true)) {
                $order->payment_status = $order->payment_status === PaymentStatus::Paid
                    ? PaymentStatus::RefundPending
                    : PaymentStatus::Voided;
                if ($from->restoresStockWhenCancelled()) {
                    $this->undoReservation($order, $actor);
                }
            }

            if ($to === OrderStatus::Delivered) {
                $order->delivered_at = now();
                if ($order->payment_method === PaymentMethod::Cash) {
                    $this->payments->record($order, $actor, null); // contra entrega: se cobra al entregar
                }
            }

            $order->status = $to;
            $order->save();
            $this->recordStatus($order, $from, $actor, $reason);
            if ($to === OrderStatus::Delivered) {
                $this->invoices->issue($order);
            }

            return $order;
        }, attempts: 3);
    }

    private function guardTransition(Order $order, OrderStatus $to, ?User $actor): void
    {
        $from = $order->status;

        if (! $from->allows($to, $order->type)) {
            throw new BusinessException('INVALID_TRANSITION', "No se puede pasar de \"{$from->label()}\" a \"{$to->label()}\"", 409);
        }
        if ($actor && ! $from->allowsRole($to, $order->type, $actor->role)) {
            throw new BusinessException('ROLE_NOT_ALLOWED', 'Tu rol no puede hacer este cambio', 403);
        }
        if ($actor?->role === UserRole::Driver && $order->driver_id !== $actor->id) {
            throw new BusinessException('NOT_YOUR_DELIVERY', 'Esta entrega no está asignada a ti', 403);
        }
        if ($to === OrderStatus::Confirmed && $order->payment_method !== PaymentMethod::Cash && $order->payment_status !== PaymentStatus::Paid) {
            throw new BusinessException('PAYMENT_REQUIRED', 'El pedido debe estar pagado antes de confirmarlo', 409);
        }
        if ($to === OrderStatus::OnTheWay && ! $order->driver_id) {
            throw new BusinessException('DRIVER_REQUIRED', 'Asigna un repartidor primero', 409);
        }
    }

    /** Asigna repartidor: lo toma el propio repartidor o lo designa caja/administracion. */
    public function assignDriver(Order $order, User $driver): Order
    {
        return DB::transaction(function () use ($order, $driver) {
            // Bloquear al repartidor impide que dos asignaciones simultaneas superen su limite.
            $driver = User::query()->lockForUpdate()->findOrFail($driver->id);
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($driver->role !== UserRole::Driver || ! $driver->is_active || $driver->branch_id !== $order->branch_id) {
                throw new BusinessException('DRIVER_INVALID', 'El usuario no es un repartidor activo de esa sucursal');
            }
            if ($order->type !== OrderType::Delivery || $order->status !== OrderStatus::Ready) {
                throw new BusinessException('NOT_ASSIGNABLE', 'Solo se asignan pedidos a domicilio en estado Listo', 409);
            }
            if ($order->driver_id) {
                throw new BusinessException('ALREADY_ASSIGNED', 'El pedido ya tiene repartidor', 409);
            }

            $active = Order::query()->where('driver_id', $driver->id)
                ->whereIn('status', [OrderStatus::Ready, OrderStatus::OnTheWay])->count();
            if ($active >= config('delivery.max_active_deliveries')) {
                throw new BusinessException('DRIVER_BUSY', 'El repartidor alcanzó su límite de entregas activas', 409);
            }

            $order->update(['driver_id' => $driver->id]);

            return $order;
        }, attempts: 3);
    }

    /** @return array<int, int> cantidad total por producto, siempre en el mismo orden para evitar deadlocks */
    private function quantities(iterable $items): array
    {
        $totals = [];
        foreach ($items as $item) {
            $totals[$item['product_id']] = ($totals[$item['product_id']] ?? 0) + $item['quantity'];
        }
        ksort($totals);

        return $totals;
    }

    /** RN-04: la condicion va dentro del UPDATE, por eso dos compras simultaneas no pueden vender la misma unidad. */
    private function takeStock(int $branchId, array $quantities, array $names): void
    {
        foreach ($quantities as $productId => $qty) {
            $updated = BranchProduct::query()
                ->where(['branch_id' => $branchId, 'product_id' => $productId, 'is_available' => true])
                ->where('stock', '>=', $qty)
                ->decrement('stock', $qty);

            if (! $updated) {
                throw new BusinessException('INSUFFICIENT_STOCK', "No hay existencias suficientes de {$names[$productId]}", 409);
            }
        }
    }

    private function undoReservation(Order $order, ?User $actor): void
    {
        $quantities = $this->quantities($order->items()->get());
        foreach ($quantities as $productId => $qty) {
            BranchProduct::query()->where(['branch_id' => $order->branch_id, 'product_id' => $productId])->increment('stock', $qty);
        }
        $this->logStock($order, $quantities, 1, 'Devolución por cancelación', $actor);

        if ($order->coupon_id) {
            Coupon::query()->whereKey($order->coupon_id)->where('used_count', '>', 0)->decrement('used_count');
        }
    }

    private function logStock(Order $order, array $quantities, int $sign, string $reason, ?User $actor): void
    {
        StockMovement::insert(array_map(fn (int $productId, int $qty) => [
            'branch_id' => $order->branch_id,
            'product_id' => $productId,
            'order_id' => $order->id,
            'user_id' => $actor?->id,
            'quantity' => $sign * $qty,
            'reason' => $reason,
            'created_at' => now(),
        ], array_keys($quantities), $quantities));
    }

    private function recordStatus(Order $order, ?OrderStatus $from, ?User $actor, ?string $reason): void
    {
        $order->history()->create([
            'user_id' => $actor?->id,
            'from_status' => $from,
            'to_status' => $order->status,
            'reason' => $reason,
        ]);

        // Avisar tarda (red externa): va a la cola y solo si la transaccion se confirma.
        SendOrderNotification::dispatchAll($order->id, $order->status);
    }
}
