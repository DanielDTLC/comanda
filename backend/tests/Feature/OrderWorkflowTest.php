<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\NotificationLog;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShop();
    }

    public function test_full_delivery_from_order_to_door(): void
    {
        $order = $this->newOrder();
        $driver = $this->staff(UserRole::Driver);

        $this->move($order, 'CONFIRMED', $this->staff(UserRole::Cashier))->assertOk();
        $this->move($order, 'PREPARING', $kitchen = $this->staff(UserRole::Kitchen))->assertOk();
        $this->move($order, 'READY', $kitchen)->assertOk();
        $this->actingAs($this->staff(UserRole::Cashier))->getJson("/api/v1/orders/{$order->public_id}/drivers")->assertOk()->assertJsonPath('data.0.active_deliveries', 0);
        $this->getJson('/api/v1/orders?active=1')->assertJsonCount(1, 'data');
        $this->actingAs($driver)->postJson("/api/v1/orders/{$order->public_id}/claim")->assertOk()->assertJsonPath('data.driver.id', $driver->id);
        $this->move($order, 'ON_THE_WAY', $driver)->assertOk();
        $this->move($order, 'DELIVERED', $driver)->assertOk()->assertJsonPath('data.payment_status', 'PAID')->assertJsonCount(6, 'data.history');
        $this->getJson('/api/v1/orders?active=1')->assertJsonCount(0, 'data');

        $this->assertSame($order->total_cents, Payment::sole()->amount_cents);
        $this->assertSame(6, NotificationLog::where('status', 'SENT')->count());
    }

    public function test_spanish_routes_create_and_move_an_order(): void
    {
        $id = $this->actingAs($this->customer)->postJson('/api/v1/pedidos', $this->payload(), ['Idempotency-Key' => 'pedido-guia-1'])->assertCreated()->json('data.id');

        $this->actingAs($this->staff(UserRole::Kitchen))->putJson("/api/v1/pedidos/{$id}/estado", ['status' => 'CONFIRMED'])->assertStatus(403);
        $this->actingAs($this->staff(UserRole::Cashier))->putJson("/api/v1/pedidos/{$id}/estado", ['status' => 'CONFIRMED'])->assertOk()->assertJsonPath('data.status', 'CONFIRMED');
    }

    public function test_steps_cannot_be_skipped_or_done_by_the_wrong_role(): void
    {
        $order = $this->newOrder();

        $this->move($order, 'DELIVERED', $this->staff(UserRole::Admin))->assertStatus(409)->assertJsonPath('code', 'INVALID_TRANSITION');
        $this->move($order, 'CONFIRMED', $this->staff(UserRole::Kitchen))->assertStatus(403);
        $this->move($order, 'CONFIRMED', $this->customer)->assertStatus(403);
    }

    public function test_staff_of_another_branch_cannot_see_the_order(): void
    {
        $order = $this->newOrder();
        $other = $this->staff(UserRole::Cashier, $this->makeBranch(['name' => 'Norte']));

        $this->actingAs($other)->getJson("/api/v1/orders/{$order->public_id}")->assertNotFound();
        $this->move($order, 'CONFIRMED', $other)->assertNotFound();
        $this->actingAs($other)->getJson('/api/v1/orders')->assertJsonCount(0, 'data');
    }

    public function test_stock_returns_only_before_preparing(): void
    {
        $cashier = $this->staff(UserRole::Cashier);
        $this->move($this->newOrder(), 'CANCELLED', $this->customer)->assertOk()->assertJsonPath('data.payment_status', 'VOIDED');
        $this->assertSame(10, $this->stock());

        $order = $this->newOrder();
        $this->move($order, 'CONFIRMED', $cashier);
        $this->move($order, 'PREPARING', $this->staff(UserRole::Kitchen));
        $this->move($order, 'CANCELLED', $cashier)->assertStatus(403);
        $this->move($order, 'CANCELLED', $this->staff(UserRole::Admin))->assertOk();
        $this->assertSame(8, $this->stock());
    }

    public function test_cancelling_needs_a_reason(): void
    {
        $this->move($this->newOrder(), 'CANCELLED', $this->customer, null)->assertStatus(422)->assertJsonValidationErrors('reason');
    }

    public function test_one_driver_per_order_and_contact_hidden_until_claimed(): void
    {
        $order = $this->newOrder();
        $admin = $this->staff(UserRole::Admin);
        foreach (['CONFIRMED', 'PREPARING', 'READY'] as $status) {
            $this->move($order, $status, $admin)->assertOk();
        }
        [$one, $two] = [$this->staff(UserRole::Driver), $this->staff(UserRole::Driver)];

        $this->actingAs($two)->getJson("/api/v1/orders/{$order->public_id}")->assertOk()->assertJsonPath('data.customer', null)->assertJsonPath('data.delivery_address', null);
        $this->actingAs($one)->postJson("/api/v1/orders/{$order->public_id}/claim")->assertOk()->assertJsonPath('data.customer.phone', '0991112222');
        $this->actingAs($two)->postJson("/api/v1/orders/{$order->public_id}/claim")->assertNotFound();
        $this->actingAs($admin)->postJson("/api/v1/orders/{$order->public_id}/assign", ['driver_id' => $two->id])->assertStatus(409)->assertJsonPath('code', 'ALREADY_ASSIGNED');
    }

    public function test_driver_has_a_limit_of_active_deliveries(): void
    {
        config(['delivery.max_active_deliveries' => 1]);
        $admin = $this->staff(UserRole::Admin);
        $driver = $this->staff(UserRole::Driver);

        foreach ([200, 409] as $expected) {
            $order = $this->newOrder();
            foreach (['CONFIRMED', 'PREPARING', 'READY'] as $status) {
                $this->move($order, $status, $admin);
            }
            $this->actingAs($driver)->postJson("/api/v1/orders/{$order->public_id}/claim")->assertStatus($expected);
        }
    }

    public function test_history_cannot_be_altered_in_the_database(): void
    {
        $entry = $this->newOrder()->history()->first();

        $this->expectExceptionMessage('inmutable');
        $entry->update(['reason' => 'alterado']);
    }
}
