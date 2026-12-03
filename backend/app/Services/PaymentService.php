<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\BusinessException;
use App\Models\CashClose;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    /** Registra el cobro total sobre un pedido ya bloqueado por la transaccion que llama. */
    public function record(Order $order, ?User $actor, ?string $reference, ?string $cardType = null): Payment
    {
        if ($order->payment_status === PaymentStatus::Paid) {
            throw new BusinessException('ALREADY_PAID', 'El pedido ya está pagado', 409);
        }

        $order->payment_status = PaymentStatus::Paid;

        return Payment::create([
            'order_id' => $order->id,
            'branch_id' => $order->branch_id,
            'user_id' => $actor?->id,
            'method' => $order->payment_method,
            'amount_cents' => $order->total_cents,
            'reference' => $reference,
            'card_type' => $cardType,
        ]);
    }

    /** Caja verifica la transferencia y anota el numero de comprobante. */
    public function confirmTransfer(Order $order, User $cashier, string $reference): Order
    {
        try {
            return DB::transaction(function () use ($order, $cashier, $reference) {
                $order = Order::query()->lockForUpdate()->findOrFail($order->id);
                if ($order->payment_method !== PaymentMethod::Transfer || $order->status !== OrderStatus::Pending) {
                    throw new BusinessException('NOT_PAYABLE', 'Solo se registran transferencias de pedidos pendientes', 409);
                }
                $this->record($order, $cashier, $reference);
                $order->save();

                return $order;
            });
        } catch (UniqueConstraintViolationException) {
            throw new BusinessException('DUPLICATE_REFERENCE', 'Ese comprobante ya se usó en otro pedido', 409);
        }
    }

    /**
     * Aviso de la pasarela. Las pasarelas repiten los avisos, asi que procesar dos veces el mismo no cambia nada.
     * Si el pago llega cuando el pedido ya se cancelo, queda por reembolsar en vez de perderse.
     */
    public function confirmCard(string $publicId, string $reference, int $amountCents, ?string $cardType = null): Order
    {
        return DB::transaction(function () use ($publicId, $reference, $amountCents, $cardType) {
            $order = Order::query()->where('public_id', $publicId)->lockForUpdate()->firstOrFail();

            if (Payment::query()->where('order_id', $order->id)->where('reference', $reference)->exists()) {
                return $order;
            }
            if ($order->payment_method !== PaymentMethod::Card) {
                throw new BusinessException('NOT_PAYABLE', 'El pedido no se paga con tarjeta', 409);
            }
            if ($amountCents !== $order->total_cents) {
                throw new BusinessException('AMOUNT_MISMATCH', 'El monto no coincide con el total del pedido');
            }

            $isDead = in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Rejected], true);
            if ($order->payment_status === PaymentStatus::RefundPending || $order->payment_status === PaymentStatus::Refunded) {
                throw new BusinessException('ALREADY_PAID', 'El pedido ya tenía un cobro', 409);
            }

            $this->record($order, null, $reference, $cardType);
            if ($isDead) {
                $order->payment_status = PaymentStatus::RefundPending;
            }
            $order->save();

            return $order;
        });
    }

    public function markRefunded(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($order->payment_status !== PaymentStatus::RefundPending) {
                throw new BusinessException('NOT_REFUNDABLE', 'El pedido no tiene un reembolso pendiente', 409);
            }
            $order->update(['payment_status' => PaymentStatus::Refunded]);

            return $order;
        });
    }

    /**
     * Cierre de caja ciego (RN-08): primero se guarda el conteo y solo despues se calcula lo esperado.
     * Cada cierre toma los cobros en efectivo que ningun cierre anterior incluyo.
     */
    public function closeCash(User $user, int $branchId, int $countedCents, ?string $notes): CashClose
    {
        return DB::transaction(function () use ($user, $branchId, $countedCents, $notes) {
            $close = CashClose::create([
                'branch_id' => $branchId, 'user_id' => $user->id, 'counted_cents' => $countedCents, 'notes' => $notes,
            ]);

            Payment::query()
                ->where(['branch_id' => $branchId, 'method' => PaymentMethod::Cash])->whereNull('cash_close_id')
                ->update(['cash_close_id' => $close->id]);

            $expected = (int) Payment::query()->where('cash_close_id', $close->id)->sum('amount_cents');
            $close->update(['expected_cents' => $expected, 'difference_cents' => $countedCents - $expected]);

            return $close;
        });
    }
}
