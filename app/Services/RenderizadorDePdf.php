<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Convierte HTML en PDF A4 con dompdf y con las opciones seguras de la constancia (R-104): sin
 * carga remota, sin PHP ni JavaScript embebidos, con los glifos usados solamente. Lo usan
 * `GeneradorDeConstancia` y `GeneradorDeActa`. Con `$pie` agrega a cada página «pie — Página X
 * de Y» sin crear páginas nuevas.
 */
class RenderizadorDePdf
{
    /**
     * @var array<string, bool|string>
     */
    public const array OPCIONES = [
        'isRemoteEnabled' => false,
        'isPhpEnabled' => false,
        'isJavascriptEnabled' => false,
        // Solo los glifos usados: unos 40 KB en lugar de más de 1 MB por documento (R-92).
        'isFontSubsettingEnabled' => true,
        'defaultFont' => 'DejaVu Sans',
        'defaultPaperSize' => 'a4',
        'defaultPaperOrientation' => 'portrait',
    ];

    private const float MARGEN_DEL_PIE = 36.0;

    private const float TAMANO_DEL_PIE = 7.5;

    public function pdf(string $html, ?string $pie = null): string
    {
        $documento = Pdf::setOption(self::OPCIONES)
            ->loadHTML($html)
            ->setPaper('a4', 'portrait');

        if ($pie === null) {
            return $documento->output();
        }

        $documento->render();
        $dompdf = $documento->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $fuente = $dompdf->getFontMetrics()->getFont('DejaVu Sans');

        if ($fuente !== null) {
            $canvas->page_text(
                self::MARGEN_DEL_PIE,
                $canvas->get_height() - self::MARGEN_DEL_PIE + 10,
                self::textoDelPie($pie),
                $fuente,
                self::TAMANO_DEL_PIE,
                [0.3, 0.3, 0.3],
            );
        }

        return $documento->output();
    }

    /**
     * Texto del pie con los marcadores de numeración de dompdf.
     */
    public static function textoDelPie(string $pie): string
    {
        return "{$pie} — Página {PAGE_NUM} de {PAGE_COUNT}";
    }
}
