<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShop();
        config(['delivery.payment_webhook_secret' => 'secreto-de-prueba']);
    }

    private function webhook(Order $order, array $overrides = [], ?int $time = null, string $secret = 'secreto-de-prueba'): TestResponse
    {
        $body = json_encode($overrides + ['order_id' => $order->public_id, 'reference' => 'TX-1', 'amount_cents' => $order->total_cents]);
        $time ??= time();

        return $this->call('POST', '/api/v1/payments/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_TIMESTAMP' => (string) $time, 'HTTP_X_SIGNATURE' => hash_hmac('sha256', "{$time}.{$body}", $secret),
        ], $body);
    }

    public function test_card_order_is_confirmed_only_after_payment(): void
    {
        $order = $this->newOrder(['payment_method' => 'CARD']);
        $cashier = $this->staff(UserRole::Cashier);

        $this->move($order, 'CONFIRMED', $cashier)->assertStatus(409)->assertJsonPath('code', 'PAYMENT_REQUIRED');
        $this->webhook($order)->assertOk()->assertJsonPath('payment_status', 'PAID');
        $this->webhook($order)->assertOk(); // la pasarela repite el aviso
        $this->move($order, 'CONFIRMED', $cashier)->assertOk();
        $this->assertSame(1, Payment::count());
    }

    public function test_webhook_rejects_bad_signature_old_notice_and_wrong_amount(): void
    {
        $order = $this->newOrder(['payment_method' => 'CARD']);

        $this->webhook($order, secret: 'otro')->assertStatus(401);
        $this->webhook($order, time: time() - 600)->assertStatus(401);
        $this->webhook($order, ['amount_cents' => 1])->assertStatus(422);
        config(['delivery.payment_webhook_secret' => null]);
        $this->webhook($order, secret: '')->assertStatus(401);
        $this->assertSame(PaymentStatus::Pending, $order->refresh()->payment_status);
    }

    public function test_unpaid_card_order_expires_and_late_payment_becomes_a_refund(): void
    {
        $order = $this->newOrder(['payment_method' => 'CARD']);
        $this->artisan('orders:expire')->assertSuccessful();
        $this->assertSame('PENDING', $order->refresh()->status->value);

        $this->travel(16)->minutes();
        $this->artisan('orders:expire')->assertSuccessful();
        $this->assertSame('CANCELLED', $order->refresh()->status->value);
        $this->assertSame(10, $this->stock());

        $this->webhook($order, time: time())->assertOk()->assertJsonPath('payment_status', 'REFUND_PENDING');
        $this->actingAs($this->staff(UserRole::Admin))->postJson("/api/v1/orders/{$order->public_id}/refund")->assertOk()->assertJsonPath('data.payment_status', 'REFUNDED');
    }

    public function test_customer_can_simulate_the_gateway_locally(): void
    {
        $order = $this->newOrder(['payment_method' => 'CARD']);
        $this->postJson("/api/v1/orders/{$order->public_id}/simulate-payment")->assertOk()->assertJsonPath('data.payment_status', 'PAID');
    }

    public function test_a_transfer_receipt_works_once(): void
    {
        $cashier = $this->staff(UserRole::Cashier);
        [$a, $b] = [$this->newOrder(['payment_method' => 'TRANSFER']), $this->newOrder(['payment_method' => 'TRANSFER'])];

        $this->actingAs($cashier)->postJson("/api/v1/orders/{$a->public_id}/transfer", ['reference' => '998'])->assertOk()->assertJsonPath('data.payment_status', 'PAID');
        $this->actingAs($cashier)->postJson("/api/v1/orders/{$b->public_id}/transfer", ['reference' => '998'])->assertStatus(409)->assertJsonPath('code', 'DUPLICATE_REFERENCE');
    }

    public function test_blind_cash_close_counts_each_payment_once(): void
    {
        $order = $this->newOrder(['type' => 'PICKUP']);
        $admin = $this->staff(UserRole::Admin);
        $cashier = $this->staff(UserRole::Cashier);
        foreach (['CONFIRMED', 'PREPARING', 'READY', 'DELIVERED'] as $status) {
            $this->move($order, $status, $admin)->assertOk();
        }

        $this->actingAs($cashier)->postJson('/api/v1/admin/cash-closes', ['counted_cents' => $order->total_cents - 100])->assertCreated()
            ->assertJsonPath('data.expected_cents', $order->total_cents)->assertJsonPath('data.difference_cents', -100);
        $this->postJson('/api/v1/admin/cash-closes', ['counted_cents' => 0])->assertCreated()->assertJsonPath('data.expected_cents', 0);
    }

    public function test_cash_close_history_and_document_stay_within_the_branch(): void
    {
        $order = $this->newOrder(['type' => 'PICKUP']);
        $admin = $this->staff(UserRole::Admin);
        $cashier = $this->staff(UserRole::Cashier);
        foreach (['CONFIRMED', 'PREPARING', 'READY', 'DELIVERED'] as $status) {
            $this->move($order, $status, $admin)->assertOk();
        }
        $id = $this->actingAs($cashier)->postJson('/api/v1/admin/cash-closes', ['counted_cents' => $order->total_cents, 'notes' => 'Turno <b>tarde</b>'])->assertCreated()->json('data.id');

        $this->getJson('/api/v1/admin/cash-closes')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user_name', $cashier->name)->assertJsonPath('data.0.payments_count', 1);
        $pdf = $this->get("/api/v1/admin/cash-closes/{$id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);

        $other = Branch::create(['name' => 'Otra', 'address' => 'Lejos', 'lat' => 0, 'lng' => 0]);
        $outsider = $this->staff(UserRole::Cashier);
        $outsider->update(['branch_id' => $other->id]);
        $this->actingAs($outsider)->getJson('/api/v1/admin/cash-closes')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/admin/cash-closes/{$id}/pdf")->assertNotFound();
        $this->actingAs($this->staff(UserRole::Kitchen))->getJson("/api/v1/admin/cash-closes/{$id}/pdf")->assertForbidden();
    }
}
