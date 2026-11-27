<?php

namespace App\Actions\Convocatorias;

use App\Enums\EstadoConvocatoria;
use App\Enums\TipoComunicado;
use App\Models\Comunicado;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\Prorroga;
use App\Services\Auditor;
use App\Services\CatalogoDeConvocatorias;
use App\Services\CronogramaDeLima;
use App\Services\RelojDeBaseDeDatos;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Prórroga del cierre de la postulación (FR-022 a FR-024, R-66, R-74). La primera sentencia es
 * el `UPDATE` condicional que mueve el cierre (y las etapas posteriores que indicó RRHH) solo
 * si, en la BD, la versión es la leída, `postulacion_cierre_en < :nuevo` y
 * `:nuevo > CURRENT_TIMESTAMP(6)`: el cierre nunca se adelanta. Vale en dos casos:
 *
 * - **Prórroga**: la postulación está en curso según la hora de la BD.
 * - **Reapertura**: la postulación ya cerró, la municipalidad estuvo suspendida durante ella
 *   (`afectada_por_suspension`) y la evaluación curricular no empezó; vuelve a «En postulación».
 *
 * En la misma transacción publica el comunicado de tipo `prorroga` con ambos cierres en hora de
 * Lima, guarda la fila en `prorrogas`, audita y programa el borrado de la caché del portal.
 * Nunca `lockForUpdate()` sobre la convocatoria (Principio II).
 */
class RegistrarProrroga
{
    public const string NO_ADELANTAR = 'El cierre nuevo debe ser posterior al cierre vigente: el cierre de la postulación no se puede adelantar.';

    public const string CIERRE_PASADO = 'El cierre nuevo debe ser posterior a la hora actual.';

    public const string POSTULACION_SIN_EMPEZAR = 'La postulación todavía no empieza: el cierre se cambia en el cronograma, con fe de erratas si la convocatoria está publicada.';

    public const string SIN_REAPERTURA = 'La postulación ya cerró: solo se puede reabrir si la municipalidad estuvo suspendida durante la postulación.';

    public const string CURRICULAR_INICIADA = 'La evaluación curricular ya empezó: la postulación ya no se puede reabrir.';

    public function __construct(
        private readonly Auditor $auditor,
        private readonly CatalogoDeConvocatorias $catalogo,
        private readonly CronogramaDeLima $cronograma,
        private readonly RelojDeBaseDeDatos $reloj,
    ) {}

    /**
     * @param  array<string, CarbonImmutable>  $posteriores  etapas desde la evaluación curricular que cambian
     *
     * @throws ValidationException
     */
    public function ejecutar(Convocatoria $convocatoria, CarbonImmutable $cierreNuevo, string $motivo, DocumentoConvocatoria $sustento, array $posteriores, int $version): Prorroga
    {
        return DB::transaction(function () use ($convocatoria, $cierreNuevo, $motivo, $sustento, $posteriores, $version): Prorroga {
            $cambios = ['postulacion_cierre_en' => $this->paraLaBd($cierreNuevo)];

            foreach (array_intersect_key($posteriores, array_flip(Convocatoria::POSTERIORES_AL_CIERRE)) as $campo => $instante) {
                $cambios[$campo] = $this->paraLaBd($instante);
            }

            $reapertura = false;
            $actualizadas = $this->condicionComun($convocatoria, $cierreNuevo, $version)
                ->whereIn('estado', [EstadoConvocatoria::Publicada, EstadoConvocatoria::EnPostulacion])
                ->where('postulacion_inicio_en', '<=', $this->reloj->expresionAhora())
                ->where('postulacion_cierre_en', '>', $this->reloj->expresionAhora())
                ->increment('version', 1, $cambios);

            if ($actualizadas === 0) {
                $reapertura = true;
                $actualizadas = $this->condicionComun($convocatoria, $cierreNuevo, $version)
                    ->whereIn('estado', [EstadoConvocatoria::EnPostulacion, EstadoConvocatoria::Cerrada])
                    ->where('afectada_por_suspension', true)
                    ->where('postulacion_cierre_en', '<=', $this->reloj->expresionAhora())
                    ->where('curricular_inicio_en', '>', $this->reloj->expresionAhora())
                    ->increment('version', 1, [...$cambios, 'estado' => EstadoConvocatoria::EnPostulacion]);
            }

            if ($actualizadas === 0) {
                throw $this->rechazo($convocatoria, $cierreNuevo, $version);
            }

            $cierreAnterior = $convocatoria->postulacion_cierre_en ?? $cierreNuevo;
            $comunicado = $this->comunicado($convocatoria, $cierreAnterior, $cierreNuevo, $motivo, $sustento, $reapertura);

            $prorroga = $convocatoria->prorrogas()->create([
                'cierre_anterior' => $cierreAnterior,
                'cierre_nuevo' => $cierreNuevo,
                'reapertura' => $reapertura,
                'motivo' => $motivo,
                'documento_id' => $sustento->id,
                'comunicado_id' => $comunicado->id,
                'registrada_por' => auth()->id(),
                'registrada_en' => $this->reloj->ahora(),
            ]);

            $this->auditor->registrar($reapertura ? 'convocatoria.reabierta' : 'convocatoria.prorrogada', $convocatoria, [
                'cierre_anterior' => $cierreAnterior->toIso8601String(),
                'cierre_nuevo' => $cierreNuevo->toIso8601String(),
                'documento_id' => $sustento->id,
                'comunicado_id' => $comunicado->id,
                'prorroga_id' => $prorroga->id,
            ]);

            $this->catalogo->invalidarConvocatoria($convocatoria, siempre: true);

            return $prorroga;
        });
    }

    /**
     * Versión leída por el formulario y el cierre que solo sube, ambos en la BD.
     *
     * @return Builder<Convocatoria>
     */
    private function condicionComun(Convocatoria $convocatoria, CarbonImmutable $cierreNuevo, int $version): Builder
    {
        $nuevo = $this->paraLaBd($cierreNuevo);

        return Convocatoria::query()
            ->whereKey($convocatoria->id)
            ->where('version', $version)
            ->where('postulacion_cierre_en', '<', $nuevo)
            ->where($this->reloj->expresionAhora(), '<', $nuevo);
    }

    private function comunicado(Convocatoria $convocatoria, CarbonImmutable $anterior, CarbonImmutable $nuevo, string $motivo, DocumentoConvocatoria $sustento, bool $reapertura): Comunicado
    {
        $cierreAnterior = $this->cronograma->finDePlazo($anterior);
        $cierreNuevo = $this->cronograma->finDePlazo($nuevo);

        return $convocatoria->comunicados()->create([
            'tipo' => TipoComunicado::Prorroga,
            'titulo' => $reapertura ? 'Reapertura de la postulación' : 'Prórroga del cierre de la postulación',
            'texto' => ($reapertura
                ? "Se reabre la postulación. Cierre anterior: {$cierreAnterior}. Cierre nuevo: {$cierreNuevo}."
                : "Se prorroga el cierre de la postulación. Cierre anterior: {$cierreAnterior}. Cierre nuevo: {$cierreNuevo}.")
                ." Motivo: {$motivo}",
            'documento_id' => $sustento->id,
            'publicado_por' => auth()->id(),
            'publicado_en' => $this->reloj->ahora(),
        ]);
    }

    /**
     * La BD ya decidió: aquí solo se explica el motivo con lo que hay ahora (la hora de la BD
     * solo sirve para elegir el mensaje).
     */
    private function rechazo(Convocatoria $convocatoria, CarbonImmutable $cierreNuevo, int $version): ValidationException
    {
        $actual = Convocatoria::query()->useWritePdo()->whereKey($convocatoria->id)->first();
        $ahora = $this->reloj->ahora();
        $cierre = $actual?->postulacion_cierre_en;
        $inicio = $actual?->postulacion_inicio_en;
        $curricular = $actual?->curricular_inicio_en;

        [$campo, $mensaje] = match (true) {
            $actual === null || $actual->version !== $version => ['version', GuardaDeConvocatoria::CAMBIO_CONCURRENTE],
            $actual->estado->esFinal() => ['version', GuardaDeConvocatoria::NO_EDITABLE],
            $actual->estado === EstadoConvocatoria::Borrador, $inicio === null || $inicio->greaterThan($ahora) => ['version', self::POSTULACION_SIN_EMPEZAR],
            $cierre !== null && $cierreNuevo->lessThanOrEqualTo($cierre) => ['cierre_nuevo', self::NO_ADELANTAR],
            $cierreNuevo->lessThanOrEqualTo($ahora) => ['cierre_nuevo', self::CIERRE_PASADO],
            ! $actual->afectada_por_suspension => ['version', self::SIN_REAPERTURA],
            $actual->estado === EstadoConvocatoria::EnEvaluacion, $curricular === null || $curricular->lessThanOrEqualTo($ahora) => ['version', self::CURRICULAR_INICIADA],
            default => ['version', GuardaDeConvocatoria::NO_EDITABLE],
        };

        return ValidationException::withMessages([$campo => $mensaje]);
    }

    private function paraLaBd(CarbonImmutable $instante): string
    {
        return $instante->utc()->format('Y-m-d H:i:s.u');
    }
}
