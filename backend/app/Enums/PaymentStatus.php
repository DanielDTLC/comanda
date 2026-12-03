<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'PENDING';
    case Paid = 'PAID';
    case RefundPending = 'REFUND_PENDING'; // cobrado, pero el pedido no se entregara
    case Refunded = 'REFUNDED';
    case Voided = 'VOIDED';                // cancelado sin cobro
}
