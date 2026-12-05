<?php

namespace App\Actions\Postulaciones;

use App\Enums\EstadoSustento;
use App\Enums\TipoBonificacion;
use App\Models\Postulacion;
use App\Models\Requisito;
use App\Models\Sustento;
use App\Services\AlmacenDeDocumentos;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Primer paso de la subida de un sustento (FR-014, FR-016, R-87, Regla 4): crea la fila
 * `pendiente` con su clave y devuelve la URL prefirmada para el `PUT` directo; el PDF nunca pasa
 * por PHP. Empieza subiendo `revision` con la guarda de plazo (R-85): eso bloquea la fila de la
 * postulación, así dos subidas a la vez no superan juntas los límites del expediente, que se
 * comprueban después en la misma transacción. Nunca consulta el límite del plan (FR-017a).
 *
 * El destino es un requisito del puesto o una bonificación activa y marcada en el borrador
 * (FR-018); la marca se lee con la fila ya bloqueada, así que desmarcar a la vez no deja
 * archivos vinculados a una bonificación sin marcar.
 */
class IniciarSubidaDeSustento
{
    private const int BYTES_POR_MB = 1048576;

    public const string BONIFICACION_SIN_MARCAR = 'Marca y guarda la bonificación antes de adjuntar su sustento.';

    public function __construct(
        private readonly GuardarBorrador $guardar,
        private readonly AlmacenDeDocumentos $almacen,
    ) {}

    /**
     * @return array{sustento: Sustento, revision: int, url: string, headers: array<string, string>, vence_en: CarbonImmutable}
     *
     * @throws ValidationException en `plazo`, `bonificacion`, `tamano_bytes` o `archivos`
     */
    public function ejecutar(Postulacion $postulacion, Requisito|TipoBonificacion $destino, string $nombre, int $tamano, string $sha256): array
    {
        return ConfirmarPostulacion::enLecturaConfirmada(function () use ($postulacion, $destino, $nombre, $tamano, $sha256): array {
            $revision = $this->guardar->subirRevision($postulacion, null);

            if ($destino instanceof TipoBonificacion) {
                $this->exigirMarcada($postulacion, $destino);
            }

            $this->comprobarLimites($postulacion, $tamano);

            $sustento = new Sustento([
                'requisito_id' => $destino instanceof Requisito ? $destino->id : null,
                'bonificacion' => $destino instanceof TipoBonificacion ? $destino : null,
                'nombre' => self::nombreVisible($nombre),
                'tamano_declarado_bytes' => $tamano,
                'sha256_declarado' => strtolower($sha256),
            ]);
            $sustento->forceFill([
                'postulacion_id' => $postulacion->id,
                'clave' => $this->almacen->claveNueva($postulacion->convocatoria),
                'estado' => EstadoSustento::Pendiente,
            ])->save();

            return ['sustento' => $sustento, 'revision' => $revision, ...$this->almacen->urlDeSubida($sustento->clave, $tamano)];
        });
    }

    /**
     * Nombre visible saneado: sin caracteres de control ni barras, de hasta 150 caracteres.
     */
    public static function nombreVisible(string $nombre): string
    {
        return Str::of($nombre)
            ->replaceMatches('/[\x00-\x1F\x7F]/u', '')
            ->replace(['/', '\\'], '-')
            ->squish()
            ->whenEmpty(fn () => Str::of('sustento.pdf'))
            ->limit(150, '')
            ->toString();
    }

    /**
     * @throws ValidationException en `bonificacion`
     */
    private function exigirMarcada(Postulacion $postulacion, TipoBonificacion $bonificacion): void
    {
        $actual = Postulacion::query()->useWritePdo()->findOrFail($postulacion->id);

        $mensaje = match (true) {
            ! in_array($bonificacion, TipoBonificacion::activasEn($actual->convocatoria), true) => GuardarBorrador::BONIFICACION_INACTIVA,
            ! in_array($bonificacion, $actual->bonificacionesDeclaradas(), true) => self::BONIFICACION_SIN_MARCAR,
            default => null,
        };

        if ($mensaje !== null) {
            throw ValidationException::withMessages(['bonificacion' => $mensaje]);
        }
    }

    /**
     * Hasta `expediente_max_archivos` archivos y `expediente_max_bytes` en el expediente, sin
     * contar los rechazados (R-87).
     *
     * @throws ValidationException
     */
    private function comprobarLimites(Postulacion $postulacion, int $tamano): void
    {
        $vinculados = $postulacion->sustentosVinculados()->where('estado', '<>', EstadoSustento::Rechazado);
        $maximoDeArchivos = (int) config('municas.expediente_max_archivos');
        $maximoDeBytes = (int) config('municas.expediente_max_bytes');

        if ((clone $vinculados)->count() >= $maximoDeArchivos) {
            throw ValidationException::withMessages(['archivos' => "Tu expediente ya tiene {$maximoDeArchivos} archivos, el máximo permitido."]);
        }

        $usados = (int) (clone $vinculados)->sum('tamano_declarado_bytes');

        if ($usados + $tamano > $maximoDeBytes) {
            throw ValidationException::withMessages(['tamano_bytes' => sprintf(
                'Tu expediente no puede pasar de %s MB; te quedan %s MB.',
                self::megas($maximoDeBytes),
                self::megas(max(0, $maximoDeBytes - $usados)),
            )]);
        }
    }

    /**
     * Megabytes con un decimal y coma, sin el «,0»: «10», «9,5».
     */
    public static function megas(int $bytes): string
    {
        $texto = number_format($bytes / self::BYTES_POR_MB, 1, ',', '');

        return str_ends_with($texto, ',0') ? substr($texto, 0, -2) : $texto;
    }
}
