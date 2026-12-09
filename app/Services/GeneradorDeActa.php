<?php

namespace App\Services;

use App\Enums\CargoComite;
use App\Enums\CondicionFinal;
use App\Enums\EstadoCurricular;
use App\Enums\EtapaDeResultados;
use App\Enums\TipoBonificacion;
use App\Models\Acta;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * PDF del acta de una etapa (FR-020, R-104): A4 vertical, de varias páginas, con una tabla por
 * puesto que repite su encabezado en cada página, las observaciones de los requisitos no
 * cumplidos (en los finales: puntajes, bonificaciones, orden de mérito, condición y la
 * justificación de cada desempate), el bloque de firmas del comité y la huella completa. Los resultados, los puestos y el
 * comité salen de la instantánea congelada en `actas.resultados`, nunca de las tablas vivas: el PDF
 * es reproducible aunque el comité corrija después. Solo el membrete (razón social y logo) es de la
 * municipalidad actual: no entra en la huella para que renombrarla no deje las actas sin vigencia.
 * El pie lleva el número del acta, la huella abreviada y la numeración.
 */
class GeneradorDeActa
{
    /** Caracteres de la huella que van en el pie. */
    private const int HUELLA_DEL_PIE = 12;

    /** Un logo más grande que esto no se incrusta: el acta no debe pesar por una imagen. */
    private const int LOGO_MAXIMO_BYTES = 262144;

    public function __construct(private readonly RenderizadorDePdf $renderizador) {}

    public function pdf(Acta $acta): string
    {
        return $this->renderizador->pdf($this->html($acta), $this->pie($acta));
    }

    public function html(Acta $acta): string
    {
        return view('pdf.acta', $this->datos($acta))->render();
    }

    /**
     * «Acta Evaluación curricular N.° 1 — huella 0123456789ab»; el renderizador agrega la
     * numeración de páginas.
     */
    public function pie(Acta $acta): string
    {
        return "Acta {$acta->etapa->etiqueta()} N.° {$acta->numero} — huella ".substr($acta->huella_resultados, 0, self::HUELLA_DEL_PIE);
    }

    /**
     * @return array<string, mixed>
     */
    private function datos(Acta $acta): array
    {
        $resultados = $acta->resultados;
        $municipalidad = $acta->municipalidad;

        return [
            'municipalidad' => $municipalidad->razon_social,
            'logo' => $this->logo($municipalidad->logo_ruta),
            'convocatoria' => (string) data_get($resultados, 'convocatoria.codigo', ''),
            'etapa' => $acta->etapa->etiqueta(),
            'finales' => $acta->etapa === EtapaDeResultados::Finales,
            'pesos' => isset($resultados['pesos']) ? ['curricular' => (int) $resultados['pesos']['curricular'], 'entrevista' => (int) $resultados['pesos']['entrevista']] : null,
            'numero' => $acta->numero,
            'generada_en' => $acta->generada_en->setTimezone('America/Lima')->format('d/m/Y H:i'),
            'huella' => $acta->huella_resultados,
            'puestos' => array_map(fn (array $puesto): array => $acta->etapa === EtapaDeResultados::Finales ? $this->puestoFinal($puesto) : $this->puesto($puesto), (array) ($resultados['puestos'] ?? [])),
            'comite' => array_map(fn (array $miembro): array => [
                'nombre' => (string) $miembro['nombre'],
                'cargo' => CargoComite::tryFrom((string) $miembro['cargo'])?->etiqueta() ?? (string) $miembro['cargo'],
                'resolucion' => 'Resolución '.$miembro['resolucion_numero'].' del '.date('d/m/Y', (int) strtotime((string) $miembro['resolucion_fecha'])),
            ], (array) ($resultados['comite'] ?? [])),
        ];
    }

    /**
     * @param  array<string, mixed>  $puesto
     * @return array<string, mixed>
     */
    private function puesto(array $puesto): array
    {
        return [
            'cargo' => (string) $puesto['cargo'],
            'plazas' => (int) $puesto['plazas'],
            'filas' => array_map(fn (array $resultado): array => [
                'codigo' => (string) $resultado['codigo'],
                'nombres' => (string) $resultado['nombres'],
                'dni_parcial' => (string) $resultado['dni_parcial'],
                'resultado' => (EstadoCurricular::tryFrom((string) $resultado['resultado']) ?? EstadoCurricular::SinEvaluar)->etiquetaPublica(),
                'observaciones' => $this->observaciones($resultado),
            ], array_values((array) ($puesto['resultados'] ?? []))),
        ];
    }

    /**
     * Un puesto de los finales: por postulación, los puntajes en centésimas ya formateados, las
     * bonificaciones aplicadas, el orden de mérito y la condición; más la justificación de cada
     * grupo desempatado, en el orden que fijó el comité.
     *
     * @param  array<string, mixed>  $puesto
     * @return array<string, mixed>
     */
    private function puestoFinal(array $puesto): array
    {
        $filas = array_values((array) ($puesto['resultados'] ?? []));
        $desempates = [];

        foreach ($filas as $fila) {
            if (($fila['justificacion_desempate'] ?? null) !== null) {
                $desempates[(string) $fila['justificacion_desempate']][(int) $fila['prioridad_desempate']] = (string) $fila['codigo'];
            }
        }

        return [
            'cargo' => (string) $puesto['cargo'],
            'plazas' => (int) $puesto['plazas'],
            'desierto' => (bool) ($puesto['desierto'] ?? false),
            'filas' => array_map(fn (array $fila): array => [
                'orden' => $fila['orden_merito'] === null ? '—' : (string) $fila['orden_merito'],
                'codigo' => (string) $fila['codigo'],
                'nombres' => (string) $fila['nombres'],
                'dni_parcial' => (string) $fila['dni_parcial'],
                'curricular' => $this->puntaje($fila['curricular'] ?? null),
                'entrevista' => $this->puntaje($fila['entrevista'] ?? null),
                'total' => $this->puntaje($fila['total'] ?? null),
                'bonificaciones' => $this->bonificacionesAplicadas((array) ($fila['bonificaciones'] ?? [])),
                'final' => $this->puntaje($fila['final'] ?? null),
                'condicion' => (CondicionFinal::tryFrom((string) $fila['resultado']) ?? CondicionFinal::NoApto)->etiqueta(),
            ], $filas),
            'desempates' => array_map(function (string $justificacion, array $codigos): array {
                ksort($codigos);

                return ['codigos' => implode(' → ', $codigos), 'justificacion' => $justificacion];
            }, array_keys($desempates), array_values($desempates)),
        ];
    }

    private function puntaje(mixed $centesimas): string
    {
        return is_int($centesimas) ? PuntajesDeEntrevista::formatear($centesimas) : '—';
    }

    /**
     * «Persona con discapacidad +11,58», una por bonificación aplicada; «—» si no hubo.
     *
     * @param  array<string, mixed>  $bonificaciones  puntos por tipo, en centésimas
     */
    private function bonificacionesAplicadas(array $bonificaciones): string
    {
        $partes = [];

        foreach ($bonificaciones as $tipo => $puntos) {
            $etiqueta = TipoBonificacion::tryFrom((string) $tipo)?->etiqueta() ?? (string) $tipo;
            $partes[] = "{$etiqueta} +".$this->puntaje($puntos);
        }

        return $partes === [] ? '—' : implode('; ', $partes);
    }

    /**
     * Observación de cada requisito que no cumple y de cada bonificación no aceptada.
     *
     * @param  array<string, mixed>  $resultado
     * @return list<string>
     */
    private function observaciones(array $resultado): array
    {
        $observaciones = [];

        foreach ((array) ($resultado['requisitos'] ?? []) as $requisito) {
            if (($requisito['cumple'] ?? null) === false) {
                $observaciones[] = $requisito['texto'].': '.($requisito['observacion'] ?? 'No cumple.');
            }
        }

        foreach ((array) ($resultado['bonificaciones'] ?? []) as $bonificacion) {
            if (($bonificacion['aceptada'] ?? null) === false) {
                $etiqueta = TipoBonificacion::tryFrom((string) $bonificacion['tipo'])?->etiqueta() ?? (string) $bonificacion['tipo'];
                $observaciones[] = "Bonificación {$etiqueta} no aceptada: ".($bonificacion['observacion'] ?? '');
            }
        }

        return $observaciones;
    }

    /**
     * El logo de la municipalidad como `data:` URI (dompdf corre sin carga remota), o nulo si no
     * hay o no se puede leer: el acta no depende de él.
     */
    private function logo(?string $ruta): ?string
    {
        if ($ruta === null) {
            return null;
        }

        try {
            $contenido = Storage::disk(config()->string('filesystems.default'))->get($ruta);
        } catch (Throwable) {
            return null;
        }

        if ($contenido === null || strlen($contenido) > self::LOGO_MAXIMO_BYTES) {
            return null;
        }

        $tipo = getimagesizefromstring($contenido)['mime'] ?? null;

        return in_array($tipo, ['image/png', 'image/jpeg'], true) ? "data:{$tipo};base64,".base64_encode($contenido) : null;
    }
}
