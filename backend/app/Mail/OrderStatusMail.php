<?php

namespace App\Mail;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Order;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class OrderStatusMail extends Mailable
{
    public function __construct(private Order $order, private OrderStatus $status, private string $body) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Pedido {$this->order->number()}: {$this->status->label()}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.order-status', with: [
            'order' => $this->order->loadMissing('items'),
            'title' => $this->title(),
            'body' => $this->body,
            'url' => url("/pedidos/{$this->order->public_id}"),
        ]);
    }

    private function title(): string
    {
        return match ($this->status) {
            OrderStatus::Pending => 'Recibimos tu pedido',
            OrderStatus::Confirmed => 'Tu pedido está confirmado',
            OrderStatus::Preparing => 'Estamos preparando tu pedido',
            OrderStatus::Ready => $this->order->type === OrderType::Pickup ? 'Ya puedes retirar tu pedido' : 'Tu pedido está listo para salir',
            OrderStatus::OnTheWay => 'Tu pedido va en camino',
            OrderStatus::Delivered => 'Tu pedido fue entregado',
            OrderStatus::Cancelled => 'Tu pedido fue cancelado',
            OrderStatus::Rejected => 'No pudimos aceptar tu pedido',
        };
    }
}
