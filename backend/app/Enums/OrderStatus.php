<?php

namespace App\Enums;

/** Maquina de estados del pedido (RF-09). Es el unico lugar donde se definen las transiciones. */
enum OrderStatus: string
{
    case Pending = 'PENDING';
    case Confirmed = 'CONFIRMED';
    case Preparing = 'PREPARING';
    case Ready = 'READY';
    case OnTheWay = 'ON_THE_WAY';
    case Delivered = 'DELIVERED';
    case Cancelled = 'CANCELLED';
    case Rejected = 'REJECTED';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente',
            self::Confirmed => 'Confirmado',
            self::Preparing => 'En preparación',
            self::Ready => 'Listo',
            self::OnTheWay => 'En camino',
            self::Delivered => 'Entregado',
            self::Cancelled => 'Cancelado',
            self::Rejected => 'Rechazado',
        };
    }

    /**
     * Destinos posibles y quien puede ejecutarlos. El administrador puede ejecutar cualquiera.
     *
     * @return array<string, list<UserRole>>
     */
    public function transitions(OrderType $type): array
    {
        return match ($this) {
            self::Pending => [
                self::Confirmed->value => [UserRole::Cashier],
                self::Rejected->value => [UserRole::Cashier],
                self::Cancelled->value => [UserRole::Customer, UserRole::Cashier],
            ],
            self::Confirmed => [
                self::Preparing->value => [UserRole::Kitchen],
                self::Cancelled->value => [UserRole::Cashier],
            ],
            self::Preparing => [
                self::Ready->value => [UserRole::Kitchen],
                self::Cancelled->value => [],
            ],
            self::Ready => ($type === OrderType::Delivery
                ? [self::OnTheWay->value => [UserRole::Driver]]
                : [self::Delivered->value => [UserRole::Cashier]]) + [self::Cancelled->value => []],
            self::OnTheWay => [
                self::Delivered->value => [UserRole::Driver],
                self::Cancelled->value => [],
            ],
            default => [],
        };
    }

    public function allows(self $to, OrderType $type): bool
    {
        return array_key_exists($to->value, $this->transitions($type));
    }

    public function allowsRole(self $to, OrderType $type, UserRole $role): bool
    {
        return $role === UserRole::Admin || in_array($role, $this->transitions($type)[$to->value] ?? [], true);
    }

    /** El stock vuelve solo si la cocina todavia no empezo a preparar (RN-05). */
    public function restoresStockWhenCancelled(): bool
    {
        return in_array($this, [self::Pending, self::Confirmed], true);
    }
}
