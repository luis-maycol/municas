<?php

namespace App\Services;

use App\Enums\TipoBonificacion;
use App\Models\Convocatoria;
use App\Models\Postulacion;
use App\Models\Puesto;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lista de postulaciones enviadas en CSV (FR-032, R-90): UTF-8 con BOM para que Excel muestre
 * tildes y eñes, separador punto y coma (el que Excel en español reparte en columnas) y una fila
 * por postulación. Se escribe en flujo y por bloques
 * (`lazyById()`), sin cargar la convocatoria entera en memoria. Los nombres los escribe el
 * postulante, así que ninguna celda puede llegar a la hoja de cálculo como fórmula.
 */
class ExportadorDePostulaciones
{
    private const array CABECERA = ['Código', 'Puesto', 'DNI', 'Nombres', 'Fecha y hora del último envío (Lima)', 'Versión', 'Bonificaciones', 'Sustentos'];

    /** Primer carácter con el que Excel y similares interpretan la celda como fórmula. */
    private const array INICIOS_DE_FORMULA = ['=', '+', '-', '@', "\t", "\r"];

    public function __construct(private readonly PostulacionesDeSeleccion $seleccion) {}

    public function flujo(Convocatoria $convocatoria, ?Puesto $puesto = null): StreamedResponse
    {
        $nombre = 'postulaciones-'.Str::slug(str_replace(['/', '\\'], '-', $convocatoria->codigo)).'.csv';

        return response()->streamDownload(function () use ($convocatoria, $puesto): void {
            $salida = fopen('php://output', 'w');

            if ($salida === false) {
                throw new \RuntimeException('No se pudo abrir la salida de la exportación.');
            }

            fwrite($salida, "\xEF\xBB\xBF");
            $this->escribir($salida, self::CABECERA);

            $this->seleccion->enviadas($convocatoria, $puesto)->lazyById(200)
                ->each(fn (Postulacion $postulacion) => $this->escribir($salida, $this->celdas($postulacion)));

            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return list<string>
     */
    private function celdas(Postulacion $postulacion): array
    {
        $fila = $this->seleccion->fila($postulacion);
        $bonificaciones = array_map(fn (string $tipo): string => TipoBonificacion::from($tipo)->etiqueta(), $fila['bonificaciones']);

        return [
            $fila['codigo'],
            $fila['puesto'],
            $fila['dni'],
            $fila['nombres'],
            CarbonImmutable::parse($fila['ultimo_envio_en'])->setTimezone('America/Lima')->format('d/m/Y H:i:s'),
            (string) $fila['numero'],
            $bonificaciones === [] ? 'Ninguna' : implode('; ', $bonificaciones),
            $this->resumenDeSustentos($fila['sustentos']),
        ];
    }

    /**
     * @param  array{total: int, verificados: int, en_verificacion: int, rechazados: int}  $sustentos
     */
    private function resumenDeSustentos(array $sustentos): string
    {
        if ($sustentos['total'] === 0) {
            return 'Sin sustentos';
        }

        return "{$sustentos['verificados']} verificados, {$sustentos['en_verificacion']} en verificación, {$sustentos['rechazados']} rechazados";
    }

    /**
     * Antepone un apóstrofo a las celdas que empiezan como fórmula (R-90).
     *
     * @param  resource  $salida
     * @param  list<string>  $celdas
     */
    private function escribir($salida, array $celdas): void
    {
        fputcsv($salida, array_map(
            fn (string $celda): string => in_array(substr($celda, 0, 1), self::INICIOS_DE_FORMULA, true) ? "'".$celda : $celda,
            $celdas,
        ), separator: ';', escape: '', eol: "\r\n");
    }
}
