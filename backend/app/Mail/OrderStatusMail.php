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
            'order' => $this->order->loadMissing(['items.product', 'customer']),
            'title' => $this->title(),
            'lead' => $this->lead(),
            'steps' => array_values($this->steps()),
            'step' => array_search($this->status->value, array_keys($this->steps()), true),
            'body' => $this->body,
            'url' => url("/pedidos/{$this->order->public_id}"),
        ]);
    }

    /** Recorrido del pedido: estado => [ícono, nombre]. Cancelado y rechazado no tienen recorrido. */
    private function steps(): array
    {
        $pickup = $this->order->type === OrderType::Pickup;
        $icons = ['PENDING' => 'order', 'CONFIRMED' => 'check', 'PREPARING' => 'fire', 'READY' => 'bag']
            + ($pickup ? [] : ['ON_THE_WAY' => 'moto']) + ['DELIVERED' => $pickup ? 'dish' : 'home'];

        $steps = [];
        foreach ($icons as $status => $icon) {
            $steps[$status] = [$icon, $status === 'PENDING' ? 'Recibido' : OrderStatus::from($status)->label()];
        }

        return $steps;
    }

    private function lead(): string
    {
        return match ($this->status) {
            OrderStatus::Pending => 'Ya lo tenemos. Te escribiremos en cada paso.',
            OrderStatus::Confirmed => 'Lo aceptamos y pasa a la cocina.',
            OrderStatus::Preparing => 'Ya está en la cocina.',
            OrderStatus::Ready => $this->order->type === OrderType::Pickup ? 'Te esperamos en el local.' : 'En cuanto salga el repartidor te avisamos.',
            OrderStatus::OnTheWay => 'El repartidor ya salió con él.',
            OrderStatus::Delivered => '¡Buen provecho! La factura te llega en otro correo.',
            OrderStatus::Cancelled => 'Ya no se preparará ni se entregará.',
            OrderStatus::Rejected => 'El local no puede atenderlo en este momento.',
        };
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
