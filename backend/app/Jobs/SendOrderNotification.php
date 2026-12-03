<?php

namespace App\Jobs;

use App\Enums\OrderStatus;
use App\Mail\OrderStatusMail;
use App\Models\NotificationLog;
use App\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Avisa al cliente del cambio de estado, fuera de la peticion HTTP.
 * Hay un trabajo por canal (log, mail, whatsapp): si uno falla, se reintenta solo ese.
 */
class SendOrderNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> segundos entre reintentos */
    public array $backoff = [10, 60];

    public function __construct(public int $orderId, public OrderStatus $status, public string $channel)
    {
        $this->onQueue('notifications');
    }

    public static function dispatchAll(int $orderId, OrderStatus $status): void
    {
        foreach (config('services.notifications.channels') as $channel) {
            self::dispatch($orderId, $status, $channel)->afterCommit();
        }
    }

    public function handle(): void
    {
        $order = Order::query()->with('customer')->findOrFail($this->orderId);
        $recipient = match ($this->channel) {
            'mail' => $order->customer->email,
            'whatsapp' => self::internationalPhone($order->customer->phone),
            default => $order->customer->phone ?? $order->customer->email,
        };
        if (! $recipient) {
            return; // sin telefono valido no hay a quien escribir por WhatsApp
        }

        $log = NotificationLog::firstOrCreate(
            ['order_id' => $order->id, 'event' => $this->status->value, 'channel' => strtoupper($this->channel)],
            [
                'recipient' => $recipient,
                'body' => "Hola {$order->customer->name}, tu pedido {$order->number()} está: {$this->status->label()}.",
                'status' => 'PENDING',
            ],
        );
        if ($log->status === 'SENT') {
            return;
        }

        match ($this->channel) {
            'mail' => Mail::to($recipient)->send(new OrderStatusMail($order, $this->status->label(), $log->body)),
            'whatsapp' => $this->whatsapp($recipient, [$order->customer->name, $order->number(), $this->status->label()]),
            default => Log::info('Notificación de pedido', ['order_id' => $order->id, 'event' => $log->event]),
        };
        $log->update(['status' => 'SENT', 'error' => null]);
    }

    public function failed(?Throwable $e): void
    {
        NotificationLog::query()
            ->where(['order_id' => $this->orderId, 'event' => $this->status->value, 'channel' => strtoupper($this->channel)])
            ->update(['status' => 'FAILED', 'error' => mb_substr((string) $e?->getMessage(), 0, 250)]);
    }

    /** Fuera de las 24 horas de conversacion, WhatsApp solo acepta plantillas aprobadas. */
    private function whatsapp(string $phone, array $values): void
    {
        $config = config('services.whatsapp');

        Http::withToken($config['token'])->connectTimeout(5)->timeout(15)
            ->post("{$config['url']}/{$config['phone_number_id']}/messages", [
                'messaging_product' => 'whatsapp',
                'to' => $phone,
                'type' => 'template',
                'template' => [
                    'name' => $config['template'],
                    'language' => ['code' => $config['language']],
                    'components' => [['type' => 'body', 'parameters' => array_map(fn ($text) => ['type' => 'text', 'text' => $text], $values)]],
                ],
            ])->throw();
    }

    /** 0991112222 o +593 99 111 2222 => 593991112222 */
    public static function internationalPhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        return match (true) {
            (bool) preg_match('/^09\d{8}$/', $digits) => '593'.substr($digits, 1),
            (bool) preg_match('/^5939\d{8}$/', $digits) => $digits,
            default => null,
        };
    }
}
