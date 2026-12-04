<?php

namespace App\Services;

use App\Enums\GrupoRequisito;
use App\Enums\NivelFormacion;
use App\Enums\TipoBonificacion;
use App\Models\Aceptacion;
use App\Models\Sustento;
use App\Models\VersionPostulacion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Una versión enviada en solo lectura (FR-027): sale de la foto inmutable (`contenido`), nunca
 * del borrador ni del perfil actual. De la BD solo se toman el estado actual de cada sustento
 * (una verificación posterior al envío puede rechazarlo, R-87) y el título de lo aceptado.
 */
class ExpedienteEnviado
{
    /** Lo que se muestra en lugar del nombre tras la supresión por plazo (FR-040). */
    public const string DATOS_ELIMINADOS = 'Datos eliminados';

    /**
     * @return array<string, mixed>
     */
    public function de(VersionPostulacion $version): array
    {
        $contenido = $version->contenido;
        $suprimidos = $version->postulacion->datos_suprimidos_en !== null;
        $sustentos = $version->sustentos()->get()->keyBy('id');

        return [
            'numero' => $version->numero,
            'enviada_en' => $version->enviada_en->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'huella' => $version->huella_expediente,
            'sello' => $version->sello,
            'constancia_lista' => $version->constancia_clave !== null,
            'puesto' => (string) data_get($contenido, 'puesto.cargo'),
            'datos_suprimidos' => $suprimidos,
            'identidad' => [
                'dni' => (string) data_get($contenido, 'identidad.dni'),
                'nombres' => $suprimidos ? self::DATOS_ELIMINADOS : (string) data_get($contenido, 'identidad.nombres'),
                'fecha_nacimiento' => (string) data_get($contenido, 'identidad.fecha_nacimiento'),
            ],
            'requisitos' => array_values(array_map(
                fn (array $requisito): array => $this->requisito($requisito, $sustentos),
                (array) data_get($contenido, 'requisitos', []),
            )),
            'bonificaciones' => array_values(array_map(
                fn (array $bonificacion): array => [
                    'tipo' => (string) $bonificacion['tipo'],
                    'etiqueta' => TipoBonificacion::from((string) $bonificacion['tipo'])->etiqueta(),
                    'sustentos' => array_values(array_map(
                        fn (array $copia): array => $this->sustento($copia, $sustentos->get((int) $copia['id'])),
                        (array) ($bonificacion['sustentos'] ?? []),
                    )),
                ],
                (array) data_get($contenido, 'bonificaciones', []),
            )),
            'aceptaciones' => $version->aceptaciones()->with(['textoLegal', 'documentoConvocatoria'])->orderBy('id')->get()
                ->map(fn (Aceptacion $aceptacion): array => [
                    'titulo' => (string) ($aceptacion->textoLegal->titulo ?? $aceptacion->documentoConvocatoria?->nombre),
                    'aceptada_en' => $aceptacion->aceptada_en->utc()->format('Y-m-d\TH:i:s.u\Z'),
                    // Un formato de la convocatoria no tiene versión: lo identifica su huella.
                    'version' => $aceptacion->textoLegal?->version,
                    'sha256' => $aceptacion->sha256_contenido,
                ])->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $requisito
     * @param  Collection<int|string, Sustento>  $sustentos
     * @return array<string, mixed>
     */
    private function requisito(array $requisito, Collection $sustentos): array
    {
        return [
            'id' => (int) $requisito['id'],
            'grupo_etiqueta' => GrupoRequisito::from((string) $requisito['grupo'])->etiqueta(),
            'texto' => (string) $requisito['texto'],
            'declaracion' => (string) $requisito['declaracion'],
            'formaciones' => array_values(array_map(
                fn (array $formacion): string => NivelFormacion::from((string) $formacion['nivel'])->etiqueta()." en {$formacion['carrera']} · {$formacion['institucion']}",
                (array) ($requisito['formaciones'] ?? []),
            )),
            'experiencias' => array_values(array_map(
                fn (array $experiencia): string => "{$experiencia['cargo']} · {$experiencia['entidad']} ({$this->periodo($experiencia)})",
                (array) ($requisito['experiencias'] ?? []),
            )),
            'sustentos' => array_values(array_map(
                fn (array $copia): array => $this->sustento($copia, $sustentos->get((int) $copia['id'])),
                (array) ($requisito['sustentos'] ?? []),
            )),
        ];
    }

    /**
     * El nombre y el tamaño son los de la versión; el estado, el actual. Solo se puede abrir si el
     * objeto sigue en el almacenamiento: uno rechazado o borrado ya no está.
     *
     * @param  array<string, mixed>  $copia
     * @return array<string, mixed>
     */
    private function sustento(array $copia, ?Sustento $actual): array
    {
        return [
            'id' => (int) $copia['id'],
            'nombre' => (string) $copia['nombre'],
            'tamano' => (int) $copia['tamano'],
            'estado' => $actual?->estado->value,
            'estado_etiqueta' => $actual?->estado->etiqueta(),
            'paginas' => $actual?->paginas,
            'motivo' => $actual?->motivo_rechazo,
            'disponible' => $actual !== null && $actual->borrado_en === null && $actual->motivo_rechazo === null,
        ];
    }

    /**
     * @param  array<string, mixed>  $experiencia
     */
    private function periodo(array $experiencia): string
    {
        $mes = fn (string $fecha): string => CarbonImmutable::parse($fecha, 'UTC')->format('m/Y');
        $hasta = (string) $experiencia['hasta'];

        return $mes((string) $experiencia['desde']).' – '.($hasta === '' ? 'actualidad' : $mes($hasta));
    }
}
