<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Exceptions\BusinessException;
use App\Jobs\ProcessInvoice;
use App\Jobs\SendInvoiceMail;
use App\Models\Invoice;
use App\Models\Order;
use App\Sri\AccessKey;
use App\Sri\Certificate;
use App\Sri\InvoiceXml;
use App\Sri\SriClient;
use App\Sri\XmlSigner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class InvoiceService
{
    public const FINAL_CONSUMER = ['id_type' => '07', 'id_number' => '9999999999999', 'name' => 'CONSUMIDOR FINAL'];

    public function __construct(private InvoiceXml $xml, private XmlSigner $signer, private SriClient $sri) {}

    /**
     * Reserva el numero de factura dentro de la transaccion que entrega el pedido: si algo falla, el numero no se pierde.
     * Firmar y enviar ocurre despues, en la cola: el repartidor no espera al SRI.
     */
    public function issue(Order $order): Invoice
    {
        $branch = $order->branch;
        $buyer = $order->billing ?? self::FINAL_CONSUMER;
        $series = ['establishment' => $branch->sri_establishment, 'emission_point' => $branch->sri_emission_point, 'mode' => config('services.sri.mode')];

        DB::table('invoice_sequences')->insertOrIgnore($series + ['last' => 0]);
        DB::table('invoice_sequences')->where($series)->increment('last'); // bloquea la fila hasta terminar la transaccion

        $invoice = Invoice::create($series + [
            'order_id' => $order->id,
            'branch_id' => $branch->id,
            'sequential' => DB::table('invoice_sequences')->where($series)->value('last'),
            'numeric_code' => str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
            'buyer_id_type' => $buyer['id_type'],
            'buyer_id' => $buyer['id_number'],
            'buyer_name' => $buyer['name'],
            'buyer_email' => $buyer['email'] ?? $order->customer->email,
            'status' => InvoiceStatus::Pending,
            'issued_at' => now(),
        ]);
        ProcessInvoice::dispatch($invoice->id)->afterCommit();

        return $invoice;
    }

    /** Avanza la factura hasta donde se pueda. Repetirlo es seguro: usa siempre la misma clave de acceso. */
    public function process(Invoice $invoice): void
    {
        try {
            if ($invoice->status === InvoiceStatus::Pending) {
                $this->send($invoice);
            }
            if ($invoice->status === InvoiceStatus::Received) {
                $this->checkAuthorization($invoice);
            }
        } catch (Throwable $e) {
            report($e);
            // Queda pendiente: "invoices:sync" la reintenta cada minuto.
            $invoice->forceFill(['message' => mb_substr($e->getMessage(), 0, 1000), 'updated_at' => now()])->save();
        }
    }

    private function send(Invoice $invoice): void
    {
        if (! $invoice->xml) {
            $ruc = (string) config('services.sri.ruc');
            if (! preg_match('/^\d{10}001$/', $ruc)) {
                throw new RuntimeException('SRI_RUC debe tener 13 dígitos y terminar en 001');
            }
            $invoice->access_key = AccessKey::for($invoice, $ruc);
            $order = $invoice->order()->with(['items', 'branch', 'payment'])->sole();
            $invoice->xml = $this->signer->sign($this->xml->build($invoice, $order), Certificate::load($invoice->mode));
            $invoice->save(); // se guarda antes de enviar: un reintento manda exactamente el mismo archivo
        }

        if ($invoice->mode === 'demo') {
            $this->finish($invoice, InvoiceStatus::Signed, 'Firmada en modo de demostración. No se envió al SRI y no tiene validez legal.');

            return;
        }

        [$status, $message] = $this->sri->send($invoice->mode, $invoice->xml);
        $invoice->update(['status' => $status, 'message' => $message]);
        if ($status === InvoiceStatus::Received) {
            sleep((int) config('services.sri.authorization_wait_seconds')); // el SRI pide esperar antes de consultar
        }
    }

    private function checkAuthorization(Invoice $invoice): void
    {
        [$status, $message, $date] = $this->sri->authorization($invoice->mode, $invoice->access_key);

        if ($status === InvoiceStatus::Received) {
            $invoice->forceFill(['message' => null, 'updated_at' => now()])->save();

            return;
        }
        $invoice->authorized_at = $date ? CarbonImmutable::parse($date)->utc() : null;
        $this->finish($invoice, $status, $message);
    }

    private function finish(Invoice $invoice, InvoiceStatus $status, ?string $message): void
    {
        $invoice->fill(['status' => $status, 'message' => $message])->save();

        if ($status !== InvoiceStatus::Rejected && $invoice->buyer_email && in_array('mail', config('services.notifications.channels'), true)) {
            SendInvoiceMail::dispatch($invoice->id);
        }
    }

    /** Tras corregir la causa del rechazo se vuelve a generar con el mismo numero, como pide el SRI. */
    public function retry(Invoice $invoice): Invoice
    {
        return DB::transaction(function () use ($invoice) {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->status !== InvoiceStatus::Rejected) {
                throw new BusinessException('NOT_RETRYABLE', 'Solo se reintentan las facturas rechazadas', 409);
            }
            $invoice->update(['status' => InvoiceStatus::Pending, 'xml' => null, 'message' => null]);
            ProcessInvoice::dispatch($invoice->id)->afterCommit();

            return $invoice;
        })->refresh();
    }
}
