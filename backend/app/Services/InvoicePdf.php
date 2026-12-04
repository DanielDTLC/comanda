<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Product;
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
            'thumbs' => $this->thumbs($invoice),
            'barcode' => 'data:image/svg+xml;base64,'.base64_encode($barcode),
        ], "Factura {$invoice->number()}");
    }

    /** Miniatura por código de línea. Solo las fotos que vienen con el sistema tienen versión para imprimir. */
    private function thumbs(Invoice $invoice): array
    {
        return Product::whereIn('id', $invoice->order->items()->select('product_id'))->pluck('image_url', 'id')
            ->mapWithKeys(fn (?string $url, int $id) => ["P{$id}" => pathinfo((string) $url, PATHINFO_FILENAME)])
            ->filter(fn (string $name) => preg_match('/^[a-z-]+$/', $name) && is_file(resource_path("pdf/{$name}.jpg")))
            ->put('ENVIO', 'envio')->all();
    }

    public static function filename(Invoice $invoice): string
    {
        return "Factura-{$invoice->number()}.pdf";
    }
}
