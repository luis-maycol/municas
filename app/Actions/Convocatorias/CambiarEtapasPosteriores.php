<?php

namespace App\Actions\Convocatorias;

use App\Enums\EstadoConvocatoria;
use App\Enums\TipoComunicado;
use App\Models\Convocatoria;
use App\Services\Auditor;
use App\Services\CatalogoDeConvocatorias;
use App\Services\RelojDeBaseDeDatos;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cambio de las etapas posteriores al cierre desde el inicio de la postulación (FR-006a, R-73).
 * Solo toca las fechas desde la evaluación curricular, nunca el inicio ni el cierre (FR-022).
 * La primera sentencia es el `UPDATE` condicional (R-66): versión leída, estado entre
 * «Publicada» y «En evaluación» e inicio de la postulación ya pasado según la BD. Antes del
 * inicio el cronograma se cambia con `GuardarCronograma` (y fe de erratas si está publicada).
 * Publica el comunicado de tipo `cambio_cronograma` con el texto de RRHH, audita el antes y el
 * después y programa el borrado de la caché del portal.
 */
class CambiarEtapasPosteriores
{
    public const string ANTES_DEL_INICIO = 'La postulación todavía no empieza: las fechas se cambian en el cronograma, con fe de erratas si la convocatoria está publicada.';

    public function __construct(
        private readonly Auditor $auditor,
        private readonly CatalogoDeConvocatorias $catalogo,
        private readonly RelojDeBaseDeDatos $reloj,
    ) {}

    /**
     * @param  array<string, CarbonImmutable>  $fechas  etapas desde la evaluación curricular que cambian
     *
     * @throws ValidationException
     */
    public function ejecutar(Convocatoria $convocatoria, array $fechas, string $textoComunicado, int $version): void
    {
        DB::transaction(function () use ($convocatoria, $fechas, $textoComunicado, $version): void {
            $fechas = array_intersect_key($fechas, array_flip(Convocatoria::POSTERIORES_AL_CIERRE));
            $cambios = array_map(fn (CarbonImmutable $instante): string => $instante->utc()->format('Y-m-d H:i:s.u'), $fechas);

            $actualizadas = Convocatoria::query()
                ->whereKey($convocatoria->id)
                ->where('version', $version)
                ->whereIn('estado', [EstadoConvocatoria::Publicada, EstadoConvocatoria::EnPostulacion, EstadoConvocatoria::Cerrada, EstadoConvocatoria::EnEvaluacion])
                ->where('postulacion_inicio_en', '<=', $this->reloj->expresionAhora())
                ->increment('version', 1, $cambios);

            if ($actualizadas === 0) {
                throw $this->rechazo($convocatoria, $version);
            }

            $antes = $this->comoTexto($convocatoria);
            $despues = [...$antes, ...array_map(fn (CarbonImmutable $instante): string => $instante->toIso8601String(), $fechas)];
            $campos = array_values(array_filter(Convocatoria::POSTERIORES_AL_CIERRE, fn (string $campo): bool => $antes[$campo] !== $despues[$campo]));

            $comunicado = $convocatoria->comunicados()->create([
                'tipo' => TipoComunicado::CambioCronograma,
                'titulo' => 'Cambio de cronograma: etapas posteriores al cierre',
                'texto' => $textoComunicado,
                'publicado_por' => auth()->id(),
                'publicado_en' => $this->reloj->ahora(),
            ]);

            $this->auditor->registrar('convocatoria.etapas_posteriores_cambiadas', $convocatoria, [
                'campos' => $campos,
                'antes' => array_intersect_key($antes, array_flip($campos)),
                'despues' => array_intersect_key($despues, array_flip($campos)),
                'comunicado_id' => $comunicado->id,
            ]);

            $this->catalogo->invalidarConvocatoria($convocatoria, siempre: true);
        });
    }

    /**
     * @return array<string, string|null>
     */
    private function comoTexto(Convocatoria $convocatoria): array
    {
        $valores = [];

        foreach (Convocatoria::POSTERIORES_AL_CIERRE as $campo) {
            $instante = $convocatoria->getAttribute($campo);
            $valores[$campo] = $instante instanceof CarbonImmutable ? $instante->toIso8601String() : null;
        }

        return $valores;
    }

    private function rechazo(Convocatoria $convocatoria, int $version): ValidationException
    {
        $actual = Convocatoria::query()->useWritePdo()->whereKey($convocatoria->id)->first();

        return ValidationException::withMessages(['version' => match (true) {
            $actual === null || $actual->version !== $version => GuardaDeConvocatoria::CAMBIO_CONCURRENTE,
            $actual->estado->esFinal() => GuardaDeConvocatoria::NO_EDITABLE,
            default => self::ANTES_DEL_INICIO,
        }]);
    }
}
