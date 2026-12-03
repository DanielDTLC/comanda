<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** El cuerpo es la representacion impresa (RIDE) y el XML firmado va adjunto. */
class InvoiceMail extends Mailable
{
    public function __construct(private Invoice $invoice) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Factura {$this->invoice->number()}");
    }

    public function content(): Content
    {
        return new Content(view: 'invoice', with: ['invoice' => $this->invoice, 'doc' => simplexml_load_string($this->invoice->xml)]);
    }

    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->invoice->xml, $this->invoice->access_key.'.xml')->withMime('application/xml')];
    }
}
