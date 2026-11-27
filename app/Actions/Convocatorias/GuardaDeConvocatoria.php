<?php

namespace App\Actions\Convocatorias;

use App\Enums\EstadoConvocatoria;
use App\Enums\TipoComunicado;
use App\Models\Comunicado;
use App\Models\Convocatoria;
use App\Services\CatalogoDeConvocatorias;
use App\Services\RelojDeBaseDeDatos;
use App\Services\RequisitosParaPublicar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Guarda de tiempo y de concurrencia de R-66: la primera sentencia de cada acción que cambia
 * una convocatoria es un `UPDATE` condicional que sube `version` solo si, en la BD, la versión
 * es la que leyó el formulario y el estado y la hora permiten el cambio. Nunca `lockForUpdate()`
 * sobre la convocatoria (Principio II): la fila queda bloqueada por el propio `UPDATE` hasta el
 * commit. Si no actualiza ninguna fila, relee del Primary y explica el motivo en `version`.
 *
 * Edición tras publicar (FR-006, FR-006a, R-73): una convocatoria `publicada` se edita solo
 * mientras `postulacion_inicio_en > CURRENT_TIMESTAMP(6)`, con el texto de una fe de erratas
 * que se publica como `Comunicado` en la misma transacción; al terminar, la acción llama a
 * `verificarQueSigaCompleta()`, que revierte todo si ya no cumple FR-019.
 *
 * Portal (FR-034): toda reserva fuera del borrador cambia algo visible, así que programa el
 * borrado de la caché del portal para después del commit; si la transacción se revierte, no se
 * borra nada.
 */
class GuardaDeConvocatoria
{
    public const string CAMBIO_CONCURRENTE = 'Otra persona cambió esta convocatoria mientras se editaba. Hay que recargar la página para ver los valores actuales.';

    public const string NO_EDITABLE = 'La convocatoria ya no se puede editar en su estado actual. Hay que recargar la página para ver su estado.';

    public const string POSTULACION_INICIADA = 'La postulación ya empezó: los puestos, requisitos, evaluación y documentos quedaron fijos.';

    public const string FALTA_FE_DE_ERRATAS = 'La convocatoria está publicada: el cambio necesita el texto de la fe de erratas, que se publica con él.';

    public const string INICIO_YA_PASADO = 'El inicio de la postulación debe ser posterior a la hora actual.';

    public const string COMITE_EN_BORRADOR = 'En un borrador, el comité se cambia desde su formulario.';

    public const string COMITE_PUBLICADO = 'Con la convocatoria publicada, cada miembro del comité se cambia con «Reemplazar» y una nueva resolución.';

    public function __construct(
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly RequisitosParaPublicar $requisitos,
        private readonly CatalogoDeConvocatorias $catalogo,
    ) {}

    /**
     * Reserva la edición de puestos, requisitos, cronograma, evaluación o datos: borrador
     * libre, o publicada antes del inicio con fe de erratas. Debe llamarse dentro de la
     * transacción de la acción.
     *
     * @return Comunicado|null la fe de erratas publicada, o nulo en un borrador
     *
     * @throws ValidationException
     */
    public function paraEditar(Convocatoria $convocatoria, int $version, ?string $feDeErratas, string $seccion): ?Comunicado
    {
        $actualizadas = Convocatoria::query()
            ->whereKey($convocatoria->id)
            ->where('version', $version)
            ->where(fn (Builder $consulta) => $this->editable($consulta))
            ->update(['version' => $version + 1]);

        if ($actualizadas === 0) {
            throw $this->rechazo($convocatoria, $version);
        }

        return $this->despuesDeReservar($convocatoria, $version + 1, $feDeErratas, $seccion);
    }

    /**
     * La misma reserva para los documentos, que no envían `version`: la página los sube y
     * confirma en segundo plano, sin un formulario que haya leído la convocatoria.
     *
     * @throws ValidationException
     */
    public function paraDocumentos(Convocatoria $convocatoria, ?string $feDeErratas): ?Comunicado
    {
        $actualizadas = Convocatoria::query()
            ->whereKey($convocatoria->id)
            ->where(fn (Builder $consulta) => $this->editable($consulta))
            ->increment('version');

        if ($actualizadas === 0) {
            throw $this->rechazo($convocatoria, null);
        }

        $version = (int) Convocatoria::query()->useWritePdo()->whereKey($convocatoria->id)->value('version');

        return $this->despuesDeReservar($convocatoria, $version, $feDeErratas, 'documentos');
    }

    /**
     * Comprueba sin reservar que las bases y los formatos se pueden subir: crear una fila
     * `pendiente` no cambia nada visible, así que no sube `version`; la confirmación sí reserva
     * con `paraDocumentos()`.
     *
     * @throws ValidationException
     */
    public function comprobarDocumentos(Convocatoria $convocatoria): void
    {
        $editable = Convocatoria::query()
            ->useWritePdo()
            ->whereKey($convocatoria->id)
            ->where(fn (Builder $consulta) => $this->editable($consulta))
            ->exists();

        if (! $editable) {
            throw $this->rechazo($convocatoria, null);
        }
    }

    /**
     * El comité completo solo se guarda en borrador; después se reemplaza miembro por miembro.
     *
     * @throws ValidationException
     */
    public function soloEnBorrador(Convocatoria $convocatoria, int $version): void
    {
        $actualizadas = Convocatoria::query()
            ->whereKey($convocatoria->id)
            ->where('version', $version)
            ->where('estado', EstadoConvocatoria::Borrador)
            ->update(['version' => $version + 1]);

        if ($actualizadas === 0) {
            $actual = $this->releer($convocatoria);

            throw ValidationException::withMessages(['version' => match (true) {
                $actual === null || $actual->version !== $version => self::CAMBIO_CONCURRENTE,
                $actual->estado->esFinal() => self::NO_EDITABLE,
                default => self::COMITE_PUBLICADO,
            }]);
        }

        $convocatoria->forceFill(['version' => $version + 1])->syncOriginalAttribute('version');
    }

    /**
     * El reemplazo de un miembro del comité vale desde que se publica y hasta la evaluación
     * (FR-014, FR-006a); en borrador se usa el formulario del comité.
     *
     * @throws ValidationException
     */
    public function paraReemplazarComite(Convocatoria $convocatoria, int $version): void
    {
        $actualizadas = Convocatoria::query()
            ->whereKey($convocatoria->id)
            ->where('version', $version)
            ->whereIn('estado', [EstadoConvocatoria::Publicada, EstadoConvocatoria::EnPostulacion, EstadoConvocatoria::Cerrada, EstadoConvocatoria::EnEvaluacion])
            ->update(['version' => $version + 1]);

        if ($actualizadas === 0) {
            $actual = $this->releer($convocatoria);

            throw ValidationException::withMessages(['version' => match (true) {
                $actual === null || $actual->version !== $version => self::CAMBIO_CONCURRENTE,
                $actual->estado === EstadoConvocatoria::Borrador => self::COMITE_EN_BORRADOR,
                default => self::NO_EDITABLE,
            }]);
        }

        $convocatoria->forceFill(['version' => $version + 1])->syncOriginalAttribute('version');
    }

    /**
     * Fuera del borrador, la convocatoria debe seguir completa (FR-006, FR-019) y con el inicio de
     * la postulación en el futuro; si no, se lanza la excepción y la transacción se revierte.
     *
     * @throws ValidationException
     */
    public function verificarQueSigaCompleta(Convocatoria $convocatoria): void
    {
        $actual = $this->releer($convocatoria);

        if ($actual === null || $actual->estado === EstadoConvocatoria::Borrador) {
            return;
        }

        $faltantes = $this->requisitos->faltantes($actual);

        if ($faltantes !== []) {
            throw RequisitosParaPublicar::excepcion($faltantes);
        }

        $inicioFuturo = Convocatoria::query()
            ->useWritePdo()
            ->whereKey($convocatoria->id)
            ->where('postulacion_inicio_en', '>', $this->reloj->expresionAhora())
            ->exists();

        if (! $inicioFuturo) {
            throw ValidationException::withMessages(['postulacion_inicio_en' => self::INICIO_YA_PASADO]);
        }
    }

    /**
     * Borrador, o publicada con el inicio de la postulación todavía en el futuro según la BD.
     *
     * @param  Builder<Convocatoria>  $consulta
     */
    private function editable(Builder $consulta): void
    {
        $consulta->where('estado', EstadoConvocatoria::Borrador)
            ->orWhere(fn (Builder $publicada) => $publicada
                ->where('estado', EstadoConvocatoria::Publicada)
                ->where('postulacion_inicio_en', '>', $this->reloj->expresionAhora()));
    }

    /**
     * @throws ValidationException
     */
    private function despuesDeReservar(Convocatoria $convocatoria, int $version, ?string $feDeErratas, string $seccion): ?Comunicado
    {
        $convocatoria->forceFill(['version' => $version])->syncOriginalAttribute('version');

        if ($this->releer($convocatoria)?->estado === EstadoConvocatoria::Borrador) {
            return null;
        }

        $texto = trim((string) $feDeErratas);

        if ($texto === '') {
            throw ValidationException::withMessages(['fe_de_erratas' => self::FALTA_FE_DE_ERRATAS]);
        }

        $this->catalogo->invalidarConvocatoria($convocatoria, siempre: true);

        return $convocatoria->comunicados()->create([
            'tipo' => TipoComunicado::FeDeErratas,
            'titulo' => "Fe de erratas: {$seccion}",
            'texto' => $texto,
            'publicado_por' => auth()->id(),
            'publicado_en' => $this->reloj->ahora(),
        ]);
    }

    private function rechazo(Convocatoria $convocatoria, ?int $version): ValidationException
    {
        $actual = $this->releer($convocatoria);

        return ValidationException::withMessages(['version' => match (true) {
            $actual === null || ($version !== null && $actual->version !== $version) => self::CAMBIO_CONCURRENTE,
            $actual->estado->esFinal() => self::NO_EDITABLE,
            default => self::POSTULACION_INICIADA,
        }]);
    }

    private function releer(Convocatoria $convocatoria): ?Convocatoria
    {
        return Convocatoria::query()->useWritePdo()->whereKey($convocatoria->id)->first();
    }
}
