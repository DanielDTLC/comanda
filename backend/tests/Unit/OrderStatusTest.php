<?php

namespace Tests\Unit;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\UserRole;
use PHPUnit\Framework\TestCase;

class OrderStatusTest extends TestCase
{
    public function test_final_states_allow_nothing(): void
    {
        foreach ([OrderStatus::Delivered, OrderStatus::Cancelled, OrderStatus::Rejected] as $final) {
            $this->assertSame([], $final->transitions(OrderType::Delivery));
        }
    }

    public function test_pickup_skips_the_road(): void
    {
        $this->assertTrue(OrderStatus::Ready->allows(OrderStatus::Delivered, OrderType::Pickup));
        $this->assertFalse(OrderStatus::Ready->allows(OrderStatus::OnTheWay, OrderType::Pickup));
        $this->assertFalse(OrderStatus::Ready->allows(OrderStatus::Delivered, OrderType::Delivery));
    }

    public function test_customer_cancels_only_while_pending(): void
    {
        $this->assertTrue(OrderStatus::Pending->allowsRole(OrderStatus::Cancelled, OrderType::Delivery, UserRole::Customer));
        $this->assertFalse(OrderStatus::Confirmed->allowsRole(OrderStatus::Cancelled, OrderType::Delivery, UserRole::Customer));
    }
}
