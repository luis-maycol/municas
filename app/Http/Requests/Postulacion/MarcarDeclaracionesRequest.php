<?php

namespace App\Http\Requests\Postulacion;

use App\Enums\TipoAceptacion;
use App\Models\Convocatoria;
use App\Services\AceptacionDeclarada;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Declaraciones marcadas en el paso «Declaraciones» (FR-019, FR-020, R-89): cada una con su tipo,
 * su referencia (texto legal o formato) y la huella del contenido que se mostró. Que sea vigente
 * y de la convocatoria lo comprueba `GuardarBorrador::declaraciones()`. `revision` es la que vio
 * el postulante (R-85).
 */
class MarcarDeclaracionesRequest extends FormRequest
{
    /** Tope de declaraciones: cuatro de ley, el consentimiento y los formatos de la convocatoria. */
    public const int MAXIMO_DE_DECLARACIONES = 50;

    public function authorize(): bool
    {
        return $this->route('convocatoria') instanceof Convocatoria;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'declaraciones' => ['nullable', 'array', 'max:'.self::MAXIMO_DE_DECLARACIONES],
            ...self::reglasDeAceptacion('declaraciones'),
            'revision' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['revision' => 'revisión'];
    }

    /**
     * Reglas de cada elemento de una lista de aceptaciones; las comparte el envío.
     *
     * @return array<string, array<mixed>>
     */
    public static function reglasDeAceptacion(string $campo): array
    {
        return [
            "{$campo}.*" => ['array:tipo,referencia,sha256'],
            "{$campo}.*.tipo" => ['required', Rule::enum(TipoAceptacion::class)],
            "{$campo}.*.referencia" => ['required', 'integer', 'min:1'],
            "{$campo}.*.sha256" => ['required', 'string', 'regex:/^[0-9a-fA-F]{64}$/'],
        ];
    }

    /**
     * Las aceptaciones validadas del campo, sin repetir tipo y referencia.
     *
     * @return list<AceptacionDeclarada>
     */
    public static function aceptacionesDe(FormRequest $request, string $campo): array
    {
        /** @var list<array{tipo: string, referencia: int|string, sha256: string}> $campos */
        $campos = array_values((array) $request->validated($campo, []));

        return array_values(collect($campos)
            ->map(AceptacionDeclarada::desde(...))
            ->unique(fn (AceptacionDeclarada $aceptada): string => "{$aceptada->tipo->value}:{$aceptada->referencia}")
            ->all());
    }

    /**
     * @return list<AceptacionDeclarada>
     */
    public function declaraciones(): array
    {
        return self::aceptacionesDe($this, 'declaraciones');
    }
}
