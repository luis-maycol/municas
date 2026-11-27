<?php

namespace App\Actions\Convocatorias;

use App\Http\Requests\Rrhh\GuardarConvocatoriaRequest;
use App\Models\Convocatoria;
use App\Services\Auditor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edita el código, el objeto y las bonificaciones (FR-001, FR-012). La auditoría guarda los
 * campos que cambiaron con su valor antes y después, salvo el objeto, que es texto libre: de él
 * solo se anota que cambió (data-model.md §Auditoría).
 */
class EditarConvocatoria
{
    /** Campos editables, en el orden del formulario. */
    private const array CAMPOS = ['codigo', 'objeto', 'bonificacion_discapacidad', 'bonificacion_ffaa'];

    /** Textos libres: se audita que cambiaron, no su valor. */
    private const array TEXTOS_LIBRES = ['objeto'];

    public function __construct(
        private readonly Auditor $auditor,
        private readonly GuardaDeConvocatoria $guarda,
    ) {}

    /**
     * @param  array{codigo: string, objeto: string, bonificacion_discapacidad?: bool, bonificacion_ffaa?: bool}  $datos
     *
     * @throws ValidationException
     */
    public function ejecutar(Convocatoria $convocatoria, array $datos, int $version, ?string $feDeErratas = null): Convocatoria
    {
        try {
            return DB::transaction(function () use ($convocatoria, $datos, $version, $feDeErratas): Convocatoria {
                $comunicado = $this->guarda->paraEditar($convocatoria, $version, $feDeErratas, 'datos');

                $antes = $convocatoria->only(self::CAMPOS);
                $convocatoria->fill($datos)->save();
                $despues = $convocatoria->only(self::CAMPOS);

                $cambiados = array_values(array_filter(self::CAMPOS, fn (string $campo): bool => $antes[$campo] !== $despues[$campo]));

                if ($cambiados !== [] || $comunicado !== null) {
                    $conValor = array_flip(array_diff($cambiados, self::TEXTOS_LIBRES));

                    $this->auditor->registrar('convocatoria.editada', $convocatoria, [
                        'seccion' => 'datos',
                        'campos' => $cambiados,
                        'antes' => array_intersect_key($antes, $conValor),
                        'despues' => array_intersect_key($despues, $conValor),
                        ...$comunicado ? ['fe_de_erratas_id' => $comunicado->id] : [],
                    ]);
                }

                $this->guarda->verificarQueSigaCompleta($convocatoria);

                return $convocatoria;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['codigo' => GuardarConvocatoriaRequest::CODIGO_REPETIDO]);
        }
    }
}
