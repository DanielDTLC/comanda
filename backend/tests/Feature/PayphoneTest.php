<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Jobs\ConfirmCardAttempt;
use App\Models\CardAttempt;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PayphoneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShop();
        config(['services.payphone.token' => 'token', 'services.payphone.store_id' => 'tienda']);
    }

    private function start(Order $order): CardAttempt
    {
        $this->actingAs($this->customer)->postJson("/api/v1/orders/{$order->public_id}/pay")->assertOk()->assertJsonPath('url', 'https://pay.example/form');

        return CardAttempt::latest('id')->first();
    }

    private function comeBack(CardAttempt $attempt, string $id = '555'): TestResponse
    {
        return $this->get("/api/v1/payments/payphone/return?id={$id}&clientTransactionId={$attempt->client_tx_id}");
    }

    /** Pasarela simulada con el formato de respuesta de la documentacion de PayPhone. */
    private function fakeGateway(array $confirm = [], int $status = 200): void
    {
        Http::fake([
            '*/api/button/Prepare' => Http::response(['paymentId' => 'x', 'payWithCard' => 'https://pay.example/form']),
            '*/api/button/V2/Confirm' => fn ($r) => Http::response($confirm + [
                'statusCode' => 3, 'transactionStatus' => 'Approved', 'clientTransactionId' => $r['clientTxId'], 'transactionId' => $r['id'],
                'amount' => Order::sole()->total_cents, 'cardType' => 'Debit',
            ], $status),
        ]);
    }

    public function test_approved_payment_is_verified_with_the_gateway(): void
    {
        $this->fakeGateway();
        $order = $this->newOrder(['payment_method' => 'CARD']);
        $attempt = $this->start($order);
        Http::assertSent(fn ($r) => $r['amount'] === $order->total_cents && $r['amount'] === $r['amountWithTax'] + $r['tax'] && $r->hasHeader('Authorization', 'Bearer token'));

        $this->comeBack($attempt)->assertRedirect("/pedidos/{$order->public_id}?pago=aprobado");
        $this->comeBack($attempt)->assertRedirect("/pedidos/{$order->public_id}?pago=aprobado"); // el cliente recarga
        $this->assertSame('PAID', $order->refresh()->payment_status->value);
        $this->assertSame(['PP-555', 'Debit'], [Payment::sole()->reference, Payment::sole()->card_type]);
    }

    public function test_declined_or_foreign_transactions_do_not_pay_the_order(): void
    {
        $this->fakeGateway(['statusCode' => 2, 'transactionStatus' => 'Canceled']);
        $order = $this->newOrder(['payment_method' => 'CARD']);
        $this->comeBack($this->start($order))->assertRedirect("/pedidos/{$order->public_id}?pago=rechazado");
        $this->assertSame('PENDING', $order->refresh()->payment_status->value);
        $this->get('/api/v1/payments/payphone/return?id=1&clientTransactionId=inventado')->assertNotFound();
    }

    public function test_a_transaction_of_another_order_is_refused(): void
    {
        $this->fakeGateway(['clientTransactionId' => 'OTRA']);
        $order = $this->newOrder(['payment_method' => 'CARD']);
        $this->comeBack($this->start($order))->assertRedirect("/pedidos/{$order->public_id}?pago=rechazado");
        $this->assertSame(0, Payment::count());
    }

    public function test_if_the_gateway_does_not_answer_it_is_verified_in_the_queue(): void
    {
        $this->fakeGateway(status: 500);
        Queue::fake([ConfirmCardAttempt::class]);
        $order = $this->newOrder(['payment_method' => 'CARD']);
        $this->comeBack($this->start($order))->assertRedirect("/pedidos/{$order->public_id}?pago=verificando");
        Queue::assertPushed(ConfirmCardAttempt::class);
        $this->assertSame('PREPARED', CardAttempt::sole()->status);
    }

    public function test_an_expired_order_is_not_confirmed_so_the_gateway_returns_the_money(): void
    {
        $this->fakeGateway();
        $order = $this->newOrder(['payment_method' => 'CARD']);
        $attempt = $this->start($order);
        $this->move($order, 'CANCELLED', $this->staff(UserRole::Admin))->assertOk();

        $this->comeBack($attempt)->assertRedirect("/pedidos/{$order->public_id}?pago=cancelado");
        Http::assertSentCount(1); // solo la preparacion
        $this->actingAs($this->customer)->postJson("/api/v1/orders/{$order->public_id}/pay")->assertStatus(409);
    }

    public function test_without_credentials_the_gateway_is_unavailable(): void
    {
        config(['services.payphone.token' => null]);
        $order = $this->newOrder(['payment_method' => 'CARD']);
        $this->postJson("/api/v1/orders/{$order->public_id}/pay")->assertStatus(503);
    }
}
