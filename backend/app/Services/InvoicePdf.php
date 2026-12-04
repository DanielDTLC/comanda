<?php

namespace App\Services;

use App\Models\Invoice;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;
use Picqer\Barcode\Renderers\SvgRenderer;
use Picqer\Barcode\Types\TypeCode128;

/** Representacion impresa (RIDE) en PDF. Sale del XML firmado: lo impreso no puede diferir de lo enviado al SRI. */
class InvoicePdf
{
    public function render(Invoice $invoice): string
    {
        $fonts = storage_path('framework/cache/dompdf'); // medidas de las letras: se calculan una sola vez
        File::ensureDirectoryExists($fonts);

        $pdf = new Dompdf(new Options([
            'fontDir' => $fonts, 'fontCache' => $fonts, 'tempDir' => sys_get_temp_dir(),
            'chroot' => [resource_path('fonts'), $fonts], 'isRemoteEnabled' => false, 'isFontSubsettingEnabled' => true,
        ]));
        foreach (['normal' => 'Regular', 'bold' => 'SemiBold'] as $weight => $file) {
            $pdf->getFontMetrics()->registerFont(['family' => 'Plex', 'style' => 'normal', 'weight' => $weight], resource_path("fonts/IBMPlexSans-{$file}.ttf"));
        }

        $bars = (new TypeCode128)->getBarcode($invoice->access_key);
        $barcode = (new SvgRenderer)->render($bars, $bars->getWidth(), 30); // un punto por barra: sin redondeos que confundan al lector
        $pdf->loadHtml(view('pdf.invoice', [
            'invoice' => $invoice,
            'doc' => simplexml_load_string($invoice->xml),
            'barcode' => 'data:image/svg+xml;base64,'.base64_encode($barcode),
        ])->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->addInfo('Title', "Factura {$invoice->number()}");
        $pdf->render();

        return $pdf->output();
    }

    public static function filename(Invoice $invoice): string
    {
        return "Factura-{$invoice->number()}.pdf";
    }
}
