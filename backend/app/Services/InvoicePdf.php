<?php

namespace App\Services;

use App\Models\Invoice;
use App\Support\Pdf;
use Picqer\Barcode\Renderers\SvgRenderer;
use Picqer\Barcode\Types\TypeCode128;

/** Representacion impresa (RIDE) en PDF. Sale del XML firmado: lo impreso no puede diferir de lo enviado al SRI. */
class InvoicePdf
{
    public function render(Invoice $invoice): string
    {
        $bars = (new TypeCode128)->getBarcode($invoice->access_key);
        $barcode = (new SvgRenderer)->render($bars, $bars->getWidth(), 30); // un punto por barra: sin redondeos que confundan al lector

        return Pdf::render('pdf.invoice', [
            'invoice' => $invoice,
            'doc' => simplexml_load_string($invoice->xml),
            'barcode' => 'data:image/svg+xml;base64,'.base64_encode($barcode),
        ], "Factura {$invoice->number()}");
    }

    public static function filename(Invoice $invoice): string
    {
        return "Factura-{$invoice->number()}.pdf";
    }
}
