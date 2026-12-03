<?php

namespace App\Jobs;

use App\Models\Invoice;
use App\Services\InvoiceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class ProcessInvoice implements ShouldQueue
{
    use Queueable;

    public int $timeout = 90;

    public function __construct(public int $invoiceId) {}

    public function handle(InvoiceService $invoices): void
    {
        // Dos procesos no envian la misma factura a la vez; si hay otro, el ya se encarga.
        Cache::lock("invoice:{$this->invoiceId}", 100)->get(
            fn () => $invoices->process(Invoice::findOrFail($this->invoiceId))
        );
    }
}
