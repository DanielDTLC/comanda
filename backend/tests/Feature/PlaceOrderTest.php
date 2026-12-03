<?php

namespace Tests\Feature;

use App\Jobs\SendOrderNotification;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PlaceOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShop();
    }

    public function test_totals_are_computed_by_the_server(): void
    {
        $option = $this->product->options->first();

        // (550 + 75) x 2 = 1250; envio a 0 km = 150; IVA 15% de 1400 = 210
        $this->placeOrder([
            'total_cents' => 1, // un total enviado por el cliente se ignora
            'items' => [['product_id' => $this->product->id, 'quantity' => 2, 'option_ids' => [$option->id], 'unit_price_cents' => 1]],
        ])->assertCreated()
            ->assertJsonPath('data.subtotal_cents', 1250)->assertJsonPath('data.delivery_fee_cents', 150)
            ->assertJsonPath('data.tax_cents', 210)->assertJsonPath('data.total_cents', 1610)
            ->assertJsonPath('data.status', 'PENDING');
    }

    public function test_quote_matches_the_order_and_changes_nothing(): void
    {
        $quote = $this->actingAs($this->customer)->postJson('/api/v1/orders/quote', $this->payload())->assertOk()->json('data.total_cents');

        $this->assertSame(10, $this->stock());
        $this->assertSame($quote, $this->placeOrder()->json('data.total_cents'));
    }

    public function test_placing_takes_stock_logs_it_and_queues_the_notice(): void
    {
        Queue::fake();
        $this->placeOrder()->assertCreated();

        $this->assertSame(8, $this->stock());
        $this->assertSame(-2, StockMovement::sole()->quantity);
        Queue::assertPushedOn('notifications', SendOrderNotification::class);
    }

    public function test_repeating_a_request_returns_the_same_order(): void
    {
        $first = $this->placeOrder([], 'compra-0001')->assertCreated();
        $this->placeOrder([], 'compra-0001')->assertOk()->assertJsonPath('data.id', $first->json('data.id'));

        $this->assertSame(1, Order::count());
        $this->assertSame(8, $this->stock());
    }

    public function test_reusing_a_key_for_another_order_is_a_conflict(): void
    {
        $this->placeOrder([], 'compra-0001')->assertCreated();
        $this->placeOrder(['notes' => 'otro'], 'compra-0001')->assertStatus(409)->assertJsonPath('code', 'IDEMPOTENCY_CONFLICT');
    }

    public function test_idempotency_key_is_required(): void
    {
        $this->actingAs($this->customer)->postJson('/api/v1/orders', $this->payload())->assertStatus(400)->assertJsonPath('code', 'IDEMPOTENCY_KEY_REQUIRED');
    }

    public function test_cannot_sell_more_than_the_stock_even_split_in_lines(): void
    {
        $line = ['product_id' => $this->product->id, 'quantity' => 6];
        $billing = ['id_type' => '05', 'id_number' => '1710034065', 'name' => 'Ana'];
        $this->placeOrder(['items' => [$line, $line], 'billing' => $billing])->assertStatus(409)->assertJsonPath('code', 'INSUFFICIENT_STOCK');

        $this->assertSame(10, $this->stock());
        $this->assertSame(0, Order::count());
    }

    public function test_address_must_be_own_and_inside_coverage(): void
    {
        $foreign = User::factory()->create()->addresses()->create(['label' => 'X', 'line' => 'X', 'lat' => -0.2, 'lng' => -78.49]);
        $this->placeOrder(['address_id' => $foreign->id])->assertStatus(422)->assertJsonPath('code', 'ADDRESS_NOT_FOUND');

        $far = $this->customer->addresses()->create(['label' => 'Lejos', 'line' => 'X', 'lat' => -0.9, 'lng' => -78.6]);
        $this->placeOrder(['address_id' => $far->id])->assertStatus(422)->assertJsonPath('code', 'OUT_OF_COVERAGE');
    }

    public function test_closed_branch_rejects_orders(): void
    {
        $this->branch->update(['opens_at' => '18:00', 'closes_at' => '02:00']);

        Carbon::setTestNow(Carbon::parse('2026-12-03 12:00', 'America/Guayaquil'));
        $this->placeOrder()->assertStatus(409)->assertJsonPath('code', 'BRANCH_CLOSED');

        Carbon::setTestNow(Carbon::parse('2026-12-04 01:00', 'America/Guayaquil')); // despues de medianoche sigue abierta
        $this->placeOrder()->assertCreated();
    }

    public function test_coupon_applies_and_respects_its_limit(): void
    {
        Coupon::create(['code' => 'DIEZ', 'type' => 'PERCENT', 'value' => 10, 'max_uses' => 1]);

        $this->placeOrder(['coupon_code' => 'diez'])->assertCreated()->assertJsonPath('data.discount_cents', 110);
        $this->placeOrder(['coupon_code' => 'DIEZ'])->assertStatus(409)->assertJsonPath('code', 'COUPON_EXHAUSTED');
        $this->assertSame(8, $this->stock());
    }

    public function test_pickup_has_no_delivery_fee_or_address(): void
    {
        $this->placeOrder(['type' => 'PICKUP', 'address_id' => null])->assertCreated()
            ->assertJsonPath('data.delivery_fee_cents', 0)->assertJsonPath('data.delivery_address', null);
    }
}
