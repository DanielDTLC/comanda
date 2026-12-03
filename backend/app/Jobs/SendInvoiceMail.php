<?php

namespace App\Jobs;

use App\Mail\InvoiceMail;
use App\Models\Invoice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendInvoiceMail implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [30, 300, 1800];

    public function __construct(public int $invoiceId)
    {
        $this->onQueue('notifications');
    }

    public function handle(): void
    {
        $invoice = Invoice::findOrFail($this->invoiceId);
        Mail::to($invoice->buyer_email)->send(new InvoiceMail($invoice));
    }
}
