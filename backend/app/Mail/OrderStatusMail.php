<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class OrderStatusMail extends Mailable
{
    public function __construct(private Order $order, private string $statusLabel, private string $body) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Pedido {$this->order->number()}: {$this->statusLabel}");
    }

    public function content(): Content
    {
        return new Content(view: 'order-status', with: ['body' => $this->body, 'url' => url("/pedidos/{$this->order->public_id}")]);
    }
}
