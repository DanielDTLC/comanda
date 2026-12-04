<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Jobs\SendOrderNotification;
use App\Mail\OrderStatusMail;
use App\Models\NotificationLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;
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

    public function test_every_status_mail_renders_with_images_that_exist(): void
    {
        $this->product->update(['image_url' => '/img/margarita.jpg']);
        foreach (['DELIVERY' => 6, 'PICKUP' => 5] as $type => $steps) {
            $order = $this->newOrder(['type' => $type]);
            foreach (OrderStatus::cases() as $status) {
                $html = (new OrderStatusMail($order, $status, 'Hola'))->render();

                $onRoute = ! in_array($status, [OrderStatus::Cancelled, OrderStatus::Rejected], true);
                $this->assertSame($onRoute && ! ($type === 'PICKUP' && $status === OrderStatus::OnTheWay), str_contains($html, "de {$steps}:"), "{$type} {$status->value}");
                $this->assertStringContainsString('/img/correo/margarita.png', $html);
                preg_match_all('#src="[^"]*(/img/[^"]+)"#', $html, $images);
                foreach ($images[1] as $image) {
                    $this->assertFileExists(public_path($image));
                }
            }
        }
    }

    public function test_brevo_sends_real_mail_except_to_test_accounts_and_over_the_limit(): void
    {
        $sent = [];
        $this->app->instance(HttpClientInterface::class, new MockHttpClient(function ($method, $url, $options) use (&$sent) {
            $sent[] = ['url' => $url, 'body' => json_decode($options['body'], true)];

            return new MockResponse('{"messageId":"1"}', ['http_code' => 201]);
        }));
        config(['mail.default' => 'brevo', 'services.brevo.key' => 'clave', 'services.mail_limits.per_recipient' => 2]);
        $order = $this->newOrder();
        $send = fn (string $to) => Mail::to($to)->send(new OrderStatusMail($order, OrderStatus::Pending, 'Hola'));

        $send('cliente@demo.test');
        $this->assertCount(0, $sent);

        $send('ana@gmail.com');
        $send('ana@gmail.com');
        $send('ana@gmail.com'); // supera el limite de esa persona
        $send('luis@gmail.com');
        $this->assertCount(3, $sent);
        $this->assertSame('https://api.brevo.com/v3/smtp/email', $sent[0]['url']);
        $this->assertSame('ana@gmail.com', $sent[0]['body']['to'][0]['email']);
        $this->assertStringContainsString('Recibimos tu pedido', $sent[0]['body']['htmlContent']);
    }

    public function test_gmail_sends_through_the_script_and_a_rejection_is_an_error(): void
    {
        config(['mail.default' => 'google', 'services.google_mail' => ['url' => 'https://script.google.com/macros/s/x/exec', 'token' => 'clave']]);
        Http::fake(['script.google.com/*' => Http::sequence()->push(['ok' => true])->push(['ok' => false, 'error' => 'Clave incorrecta'])]);
        $mail = new OrderStatusMail($this->newOrder(), OrderStatus::Ready, 'Hola');
        $mail->attachData('contenido', 'a.pdf', ['mime' => 'application/pdf']);

        Mail::to('ana@gmail.com')->send($mail);
        Http::assertSent(fn ($r) => $r['token'] === 'clave' && $r['to'] === 'ana@gmail.com' && str_contains($r['html'], 'Ver el pedido')
            && $r['attachments'] === [['name' => 'a.pdf', 'type' => 'application/pdf', 'data' => base64_encode('contenido')]]);

        $this->expectExceptionMessage('Clave incorrecta');
        Mail::to('ana@gmail.com')->send(new OrderStatusMail($this->newOrder(), OrderStatus::Ready, 'Hola'));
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
