<?php

namespace App\Mail;

use App\Models\Invoice;
use App\Services\InvoicePdf;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Factura en PDF (representacion impresa) y en XML firmado, que es el documento original. */
class InvoiceMail extends Mailable
{
    public function __construct(private Invoice $invoice) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Factura {$this->invoice->number()}");
    }

    public function content(): Content
    {
        $order = $this->invoice->loadMissing(['order.items.product', 'order.customer'])->order;

        return new Content(view: 'mail.invoice', with: [
            'invoice' => $this->invoice,
            'doc' => simplexml_load_string($this->invoice->xml),
            'photos' => $order->items->mapWithKeys(fn ($i) => ["P{$i->product_id}" => $i->product->mailPhoto()])->put('ENVIO', url('/img/correo/envio.png')),
            'customer' => $order->customer->name,
            'url' => url("/pedidos/{$order->public_id}"),
        ]);
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => app(InvoicePdf::class)->render($this->invoice), InvoicePdf::filename($this->invoice))->withMime('application/pdf'),
            Attachment::fromData(fn () => $this->invoice->xml, $this->invoice->access_key.'.xml')->withMime('application/xml'),
        ];
    }
}
