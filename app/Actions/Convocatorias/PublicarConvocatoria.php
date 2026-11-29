<?php

namespace App\Actions\Convocatorias;

use App\Enums\EstadoConvocatoria;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Services\Auditor;
use App\Services\CatalogoDeConvocatorias;
use App\Services\LimitesDelPlan;
use App\Services\RelojDeBaseDeDatos;
use App\Services\RequisitosParaPublicar;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Publica un borrador (FR-009, FR-010, FR-019 a FR-021, R-66, R-77). En una transacción:
 *
 * 1. Bloquea la fila de la municipalidad (`lockForUpdate()` sobre `municipalidades`, nunca
 *    sobre la convocatoria): dos publicaciones simultáneas se ordenan aquí y la segunda ve el
 *    conteo nuevo.
 * 2. Comprueba que la municipalidad esté activa y la lista completa de faltantes.
 * 3. Comprueba el límite de convocatorias activas del plan.
 * 4. Hace el `UPDATE` condicional `estado = 'borrador'` con la versión leída y el inicio de la
 *    postulación en el futuro según la BD; fija `publicada_en` con la hora de la BD.
 * 5. Programa el borrado de la caché del portal para después del commit (FR-034).
 */
class PublicarConvocatoria
{
    public const string MUNICIPALIDAD_NO_ACTIVA = 'La municipalidad no está activa: no se puede publicar.';

    public const string INICIO_PASADO = 'El inicio de la postulación ya pasó: debe ser posterior a la hora actual para publicar.';

    public function __construct(
        private readonly Auditor $auditor,
        private readonly LimitesDelPlan $limites,
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly RequisitosParaPublicar $requisitos,
        private readonly CatalogoDeConvocatorias $catalogo,
    ) {}

    /**
     * @throws ValidationException
     */
    public function ejecutar(Convocatoria $convocatoria, int $version): void
    {
        DB::transaction(function () use ($convocatoria, $version): void {
            $municipalidad = Municipalidad::query()->whereKey($convocatoria->tenant_id)->lockForUpdate()->firstOrFail();

            if (! $municipalidad->estaActiva()) {
                throw ValidationException::withMessages(['convocatoria' => self::MUNICIPALIDAD_NO_ACTIVA]);
            }

            $actual = Convocatoria::query()->useWritePdo()->whereKey($convocatoria->id)->firstOrFail();

            if ($actual->version !== $version) {
                throw ValidationException::withMessages(['version' => GuardaDeConvocatoria::CAMBIO_CONCURRENTE]);
            }

            if ($actual->estado !== EstadoConvocatoria::Borrador) {
                throw ValidationException::withMessages(['version' => GuardaDeConvocatoria::NO_EDITABLE]);
            }

            $faltantes = $this->requisitos->faltantesParaPublicar($actual);

            if ($faltantes !== []) {
                throw RequisitosParaPublicar::excepcion($faltantes);
            }

            if (! $this->limites->puedePublicarConvocatoria($municipalidad)) {
                throw ValidationException::withMessages(['limite' => $this->limites->motivoDeRechazoConvocatorias($municipalidad)]);
            }

            $publicadas = Convocatoria::query()
                ->whereKey($convocatoria->id)
                ->where('version', $version)
                ->where('estado', EstadoConvocatoria::Borrador)
                ->where('postulacion_inicio_en', '>', $this->reloj->expresionAhora())
                ->update([
                    'estado' => EstadoConvocatoria::Publicada,
                    'publicada_en' => $this->reloj->expresionAhora(),
                    'version' => $version + 1,
                ]);

            if ($publicadas === 0) {
                $versionActual = Convocatoria::query()->useWritePdo()->whereKey($convocatoria->id)->value('version');

                throw ValidationException::withMessages([
                    'version' => $versionActual === $version ? self::INICIO_PASADO : GuardaDeConvocatoria::CAMBIO_CONCURRENTE,
                ]);
            }

            $this->auditor->registrar('convocatoria.publicada', $convocatoria, [
                'estado_anterior' => EstadoConvocatoria::Borrador->value,
                'estado_nuevo' => EstadoConvocatoria::Publicada->value,
            ]);

            $this->catalogo->invalidarConvocatoria($convocatoria, siempre: true);
        });
    }
}
