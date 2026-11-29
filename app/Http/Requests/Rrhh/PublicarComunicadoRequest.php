<?php

namespace App\Http\Requests\Rrhh;

use App\Enums\TipoComunicado;
use App\Enums\TipoDocumento;
use App\Http\Requests\Rrhh\Concerns\ConDocumentoDeLaConvocatoria;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Comunicado o fe de erratas que publica RRHH (FR-025, FR-026): los tipos del sistema
 * (prórroga, cancelación, cambio de cronograma) no se pueden enviar a mano. El PDF es opcional:
 * un adjunto de comunicado ya verificado de esta convocatoria.
 */
class PublicarComunicadoRequest extends FormRequest
{
    use ConDocumentoDeLaConvocatoria;

    public const string ADJUNTO_INVALIDO = 'El PDF adjunto debe estar subido y verificado en esta convocatoria.';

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
            'tipo' => ['required', Rule::in([TipoComunicado::Comunicado->value, TipoComunicado::FeDeErratas->value])],
            'titulo' => ['required', 'string', 'max:150'],
            'texto' => ['required', 'string', 'max:5000'],
            'documento_id' => ['nullable', 'integer', function (string $atributo, mixed $valor, Closure $fallar): void {
                if ($this->adjunto() === null) {
                    $fallar(self::ADJUNTO_INVALIDO);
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
            'tipo.required' => 'Falta elegir si es un comunicado o una fe de erratas.',
            'tipo.in' => 'Solo se publican a mano comunicados y fe de erratas; los de prórroga, cancelación y cambio de cronograma los publica el sistema.',
            'titulo.required' => 'Falta el título del comunicado.',
            'titulo.max' => 'El título puede tener hasta 150 caracteres.',
            'texto.required' => 'Falta el texto del comunicado.',
            'texto.max' => 'El texto puede tener hasta 5 000 caracteres.',
            'documento_id.integer' => self::ADJUNTO_INVALIDO,
        ];
    }

    public function tipo(): TipoComunicado
    {
        return TipoComunicado::from($this->string('tipo')->toString());
    }

    public function adjunto(): ?DocumentoConvocatoria
    {
        return $this->documentoVerificado(TipoDocumento::AdjuntoComunicado);
    }
}
