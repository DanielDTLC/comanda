<?php

namespace App\Support;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;

/** Convierte una vista en PDF A4 con la letra del sistema. */
class Pdf
{
    public static function render(string $view, array $data, string $title): string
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

        $pdf->getFontMetrics()->registerFont(['family' => 'Bowlby', 'style' => 'normal', 'weight' => 'normal'], resource_path('fonts/BowlbyOne-Regular.ttf'));

        $pdf->loadHtml(view($view, $data)->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->addInfo('Title', $title);
        $pdf->render();

        return $pdf->output();
    }

    /** Ilustración de resources/pdf, incluida en el propio documento. */
    public static function image(string $name): string
    {
        return 'data:image/jpeg;base64,'.base64_encode(File::get(resource_path("pdf/{$name}.jpg")));
    }
}
