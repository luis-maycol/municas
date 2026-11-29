<?php

namespace App\Http\Requests\Rrhh;

use App\Enums\TipoDocumento;
use App\Http\Requests\Rrhh\Concerns\ConDocumentoDeLaConvocatoria;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Cancelación de una convocatoria (FR-027): motivo de hasta 1 000 caracteres, un sustento de
 * cancelación en PDF ya verificado y la `version` que leyó la página (R-66).
 */
class CancelarConvocatoriaRequest extends FormRequest
{
    use ConDocumentoDeLaConvocatoria;

    public const string SIN_SUSTENTO = 'Hay que adjuntar el sustento de la cancelación en PDF, ya verificado.';

    public function authorize(): bool
    {
        $convocatoria = $this->route('convocatoria');

        return $convocatoria instanceof Convocatoria && ($this->user()?->can('update', $convocatoria) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'max:1000'],
            'documento_id' => ['required', 'integer', function (string $atributo, mixed $valor, Closure $fallar): void {
                if ($this->sustento() === null) {
                    $fallar(self::SIN_SUSTENTO);
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motivo.required' => 'Falta el motivo de la cancelación.',
            'motivo.max' => 'El motivo puede tener hasta 1 000 caracteres.',
            'documento_id.required' => self::SIN_SUSTENTO,
            'documento_id.integer' => self::SIN_SUSTENTO,
        ];
    }

    public function motivo(): string
    {
        return trim($this->string('motivo')->toString());
    }

    public function sustento(): ?DocumentoConvocatoria
    {
        return $this->documentoVerificado(TipoDocumento::SustentoCancelacion);
    }

    public function version(): int
    {
        return $this->integer('version');
    }
}
