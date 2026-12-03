<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Jobs\SendOrderNotification;
use App\Mail\OrderStatusMail;
use App\Models\NotificationLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShop();
        config(['services.whatsapp.token' => 'token', 'services.whatsapp.phone_number_id' => '123']);
    }

    public function test_each_channel_sends_once_even_if_the_job_repeats(): void
    {
        config(['services.notifications.channels' => ['mail', 'whatsapp']]);
        Mail::fake();
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid']]])]);
        $order = $this->newOrder();
        SendOrderNotification::dispatchSync($order->id, OrderStatus::Pending, 'whatsapp');
        SendOrderNotification::dispatchSync($order->id, OrderStatus::Pending, 'mail');

        Mail::assertSent(OrderStatusMail::class, 1);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/123/messages') && $r['to'] === '593991112222'
            && $r['template']['components'][0]['parameters'][1]['text'] === $order->number());
        $this->assertSame(2, NotificationLog::where('status', 'SENT')->count());
    }

    public function test_a_final_failure_is_recorded(): void
    {
        config(['services.notifications.channels' => []]);
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'plantilla no aprobada']], 400)]);
        $order = $this->newOrder();
        try {
            SendOrderNotification::dispatchSync($order->id, OrderStatus::Pending, 'whatsapp');
        } catch (\Throwable) {
            // el trabajador de cola haria los reintentos
        }
        $log = NotificationLog::sole();
        $this->assertSame('FAILED', $log->status);
        $this->assertStringContainsString('400', $log->error);
    }
}
