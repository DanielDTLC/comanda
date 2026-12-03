<?php

namespace App\Enums;

enum OrderType: string
{
    case Delivery = 'DELIVERY';
    case Pickup = 'PICKUP';
}
