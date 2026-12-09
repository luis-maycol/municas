<?php

namespace App\Services;

use App\Enums\TipoBonificacion;
use App\Models\VersionPostulacion;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Str;

/**
 * PDF de la constancia de una versión enviada (FR-024, FR-026, R-88): una sola página A4, sin
 * numeración de páginas, con la plantilla `resources/views/pdf/constancia.blade.php`. Todo lo que
 * muestra sale de la fila de la versión y de su `contenido`, así que cambiar después la razón
 * social o el cargo no la altera; solo la dirección del QR usa el identificador corto actual de
 * la municipalidad, que el contenido no guarda.
 *
 * dompdf corre sin carga remota, sin PHP ni JavaScript embebidos: la plantilla no pide nada a la
 * red y el QR va incrustado como `data:` URI en SVG (`bacon/bacon-qr-code`, sin imagick). Si un
 * texto es muy largo se acorta, nunca se agrega otra página.
 */
class GeneradorDeConstancia
{
    /** Largo máximo de cada texto variable, para que todo quepa en una página. */
    private const array LARGOS = ['municipalidad' => 120, 'convocatoria' => 80, 'puesto' => 120, 'nombres' => 100];

    private const int LADO_DEL_QR = 160;

    public function __construct(private readonly RenderizadorDePdf $renderizador) {}

    public function pdf(VersionPostulacion $version): string
    {
        return $this->renderizador->pdf($this->html($version));
    }

    public function html(VersionPostulacion $version): string
    {
        return view('pdf.constancia', $this->datos($version))->render();
    }

    /**
     * @return array<string, string|int>
     */
    private function datos(VersionPostulacion $version): array
    {
        $contenido = $version->contenido;
        $texto = fn (string $seccion, string $campo): string => (string) data_get($contenido, "{$seccion}.{$campo}", '');
        $codigo = $texto('postulacion', 'codigo');
        $dni = $texto('identidad', 'dni');
        $verificacion = route('portal.constancias.show', [$version->municipalidad->slug, $codigo]);

        return [
            'municipalidad' => Str::limit($texto('municipalidad', 'razon_social'), self::LARGOS['municipalidad']),
            'convocatoria' => Str::limit($texto('convocatoria', 'codigo'), self::LARGOS['convocatoria']),
            'puesto' => Str::limit($texto('puesto', 'cargo'), self::LARGOS['puesto']),
            'nombres' => Str::limit($texto('identidad', 'nombres'), self::LARGOS['nombres']),
            'bonificaciones' => implode('; ', array_map(
                fn (array $bonificacion): string => TipoBonificacion::from((string) $bonificacion['tipo'])->etiqueta(),
                (array) data_get($contenido, 'bonificaciones', []),
            )) ?: 'Ninguna',
            'dni' => '****'.substr($dni, -4),
            'codigo' => substr($codigo, 0, 5).'-'.substr($codigo, 5),
            'numero' => $version->numero,
            'enviada_en' => $version->enviada_en->setTimezone('America/Lima')->format('d/m/Y H:i:s'),
            'huella' => $version->huella_expediente,
            'sello' => (string) $version->sello,
            'verificacion' => $verificacion,
            'qr' => 'data:image/svg+xml;base64,'.base64_encode($this->qr($verificacion)),
        ];
    }

    private function qr(string $url): string
    {
        $renderer = new ImageRenderer(new RendererStyle(self::LADO_DEL_QR, 1), new SvgImageBackEnd);

        return (new Writer($renderer))->writeString($url);
    }
}
