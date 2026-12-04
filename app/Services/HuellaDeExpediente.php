<?php

namespace App\Services;

use App\Enums\TipoBonificacion;
use App\Models\ExperienciaLaboral;
use App\Models\FormacionAcademica;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\Requisito;
use App\Models\Sustento;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Huella del expediente (R-86, FR-025, SC-008): el SHA-256 de la serialización canónica del
 * `contenido` de una versión. La canónica ordena las claves de los mapas en todos los niveles
 * (las listas conservan su orden), no escapa Unicode ni barras y solo admite enteros y cadenas:
 * un decimal lanza una excepción, porque su representación no es estable. MySQL reordena las
 * claves de una columna JSON, así que la verificación siempre vuelve a canonizar con este
 * servicio en lugar de comparar los bytes guardados.
 *
 * `contenido(...)` arma ese documento desde la postulación: el puesto, la identidad, la ficha
 * por requisito (US2), las aceptaciones (US3) y las bonificaciones declaradas (US7).
 */
class HuellaDeExpediente
{
    public const int ESQUEMA = 1;

    /**
     * Foto del expediente del esquema 1 (data-model.md) a partir del borrador: código, razón
     * social, convocatoria, puesto, la copia de la identidad del postulante tal como está al
     * enviar (FR-036) y, por requisito en el orden del puesto, su texto, la declaración, la copia
     * de las entradas del perfil elegidas (FR-013) y sus sustentos por ID con el tamaño y el
     * SHA-256 declarados (R-86). Cada bonificación declarada va con sus sustentos, en el orden de
     * `TipoBonificacion` (FR-018). Las aceptaciones, ya comparadas con lo vigente, van en el orden
     * recibido (por tipo y referencia) con la versión del texto o el ID del formato y la huella
     * aceptada (R-89). Nada depende de la hora del envío.
     *
     * @param  list<DeclaracionRequerida>  $aceptaciones
     * @return array<string, mixed>
     */
    public function contenido(Postulacion $postulacion, Postulante $postulante, array $aceptaciones = []): array
    {
        $postulacion->loadMissing(['municipalidad', 'convocatoria', 'puesto']);
        $sustentos = $postulacion->sustentosDelExpediente();

        return [
            'esquema' => self::ESQUEMA,
            'postulacion' => ['codigo' => $postulacion->codigo],
            'municipalidad' => ['razon_social' => $postulacion->municipalidad->razon_social],
            'convocatoria' => ['id' => $postulacion->convocatoria->id, 'codigo' => $postulacion->convocatoria->codigo],
            'puesto' => ['id' => $postulacion->puesto->id, 'cargo' => $postulacion->puesto->cargo],
            'identidad' => [
                'dni' => (string) $postulante->dni,
                'nombres' => (string) $postulante->nombres,
                'fecha_nacimiento' => $postulante->fecha_nacimiento->format('Y-m-d'),
            ],
            'requisitos' => $postulacion->puesto->requisitos()->orderBy('orden')->orderBy('id')->get()
                ->map(fn (Requisito $requisito): array => $this->ficha($postulacion, $postulante, $requisito, $sustentos))
                ->values()
                ->all(),
            'bonificaciones' => array_map(fn (TipoBonificacion $bonificacion): array => [
                'tipo' => $bonificacion->value,
                'sustentos' => $this->copias($sustentos->where('bonificacion', $bonificacion)),
            ], $postulacion->bonificacionesDeclaradas()),
            'aceptaciones' => array_map(fn (DeclaracionRequerida $aceptacion): array => $aceptacion->enContenido(), $aceptaciones),
        ];
    }

    /**
     * Ficha de un requisito: solo enteros y cadenas.
     *
     * @param  Collection<int, Sustento>  $sustentos
     * @return array<string, mixed>
     */
    private function ficha(Postulacion $postulacion, Postulante $postulante, Requisito $requisito, Collection $sustentos): array
    {
        $respuesta = (array) data_get($postulacion->borrador, "respuestas.{$requisito->id}", []);
        $ids = fn (string $campo): array => array_map('intval', (array) ($respuesta[$campo] ?? []));

        return [
            'id' => $requisito->id,
            'grupo' => $requisito->grupo->value,
            'texto' => $requisito->descripcion,
            'declaracion' => (string) ($respuesta['declaracion'] ?? ''),
            'formaciones' => $postulante->formaciones()->whereKey($ids('formaciones'))->orderBy('id')->get()
                ->map(fn (FormacionAcademica $formacion): array => [
                    'nivel' => $formacion->nivel->value,
                    'institucion' => $formacion->institucion,
                    'carrera' => $formacion->carrera,
                    'obtenida_en' => $formacion->fecha_obtencion->format('Y-m-d'),
                ])->values()->all(),
            'experiencias' => $postulante->experiencias()->whereKey($ids('experiencias'))->orderBy('id')->get()
                ->map(fn (ExperienciaLaboral $experiencia): array => [
                    'entidad' => $experiencia->entidad,
                    'cargo' => $experiencia->cargo,
                    'funciones' => (string) $experiencia->funciones,
                    'desde' => $experiencia->fecha_inicio->format('Y-m-d'),
                    'hasta' => $experiencia->fecha_fin?->format('Y-m-d') ?? '',
                    'actual' => $experiencia->actual ? 1 : 0,
                    'sector_publico' => $experiencia->es_sector_publico ? 1 : 0,
                ])->values()->all(),
            'sustentos' => $this->copias($sustentos->where('requisito_id', $requisito->id)),
        ];
    }

    /**
     * @param  Collection<int, Sustento>  $sustentos
     * @return list<array{id: int, nombre: string, tamano: int, sha256: string}>
     */
    private function copias(Collection $sustentos): array
    {
        return array_values($sustentos->sortBy('id')
            ->map(fn (Sustento $sustento): array => [
                'id' => $sustento->id,
                'nombre' => $sustento->nombre,
                'tamano' => $sustento->tamano_declarado_bytes,
                'sha256' => $sustento->sha256_declarado,
            ])->all());
    }

    /**
     * @param  array<mixed>  $contenido
     */
    public function canonica(array $contenido): string
    {
        return json_encode($this->ordenar($contenido), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * SHA-256 hexadecimal de la canónica.
     *
     * @param  array<mixed>  $contenido
     */
    public function calcular(array $contenido): string
    {
        return hash('sha256', $this->canonica($contenido));
    }

    private function ordenar(mixed $valor): mixed
    {
        if (is_float($valor)) {
            throw new InvalidArgumentException('El contenido de una versión solo admite enteros y cadenas: hay un decimal.');
        }

        if (! is_array($valor)) {
            return $valor;
        }

        $ordenado = array_map($this->ordenar(...), $valor);

        if (! array_is_list($ordenado)) {
            ksort($ordenado, SORT_STRING);
        }

        return $ordenado;
    }
}
