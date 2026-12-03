<?php

namespace App\Console\Commands;

use App\Enums\InvoiceStatus;
use App\Jobs\ProcessInvoice;
use App\Models\Invoice;
use Illuminate\Console\Command;

class SyncInvoices extends Command
{
    protected $signature = 'invoices:sync';

    protected $description = 'Reintenta las facturas sin enviar y consulta las que el SRI sigue procesando';

    public function handle(): int
    {
        // Las mas antiguas primero, en tandas: si el SRI estuvo caido no se le envia todo de golpe.
        $ids = Invoice::query()->whereIn('status', [InvoiceStatus::Pending, InvoiceStatus::Received])
            ->where('updated_at', '<', now()->subMinute())->orderBy('updated_at')->limit(50)->pluck('id');
        $ids->each(fn (int $id) => ProcessInvoice::dispatch($id));
        $this->info("Facturas en cola: {$ids->count()}");

        return self::SUCCESS;
    }
}
