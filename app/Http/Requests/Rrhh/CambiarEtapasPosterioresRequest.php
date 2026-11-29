<?php

namespace App\Http\Requests\Rrhh;

use App\Http\Requests\Rrhh\Concerns\ConEtapasPosteriores;
use App\Models\Convocatoria;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Cambio de las etapas posteriores al cierre desde el inicio de la postulación (FR-006a, R-73):
 * solo las fechas desde la evaluación curricular, con el texto del comunicado que se publica.
 * El inicio y el cierre de la postulación no se leen aunque lleguen (FR-022).
 */
class CambiarEtapasPosterioresRequest extends FormRequest
{
    use ConEtapasPosteriores;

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
            'texto_comunicado' => ['required', 'string', 'max:5000'],
            ...$this->reglasDeEtapasPosteriores(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'texto_comunicado.required' => 'Falta el texto del comunicado que explica el cambio de fechas.',
            'texto_comunicado.max' => 'El comunicado puede tener hasta 5 000 caracteres.',
            ...$this->mensajesDeEtapasPosteriores(),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validador): void {
                $convocatoria = $this->route('convocatoria');

                if ($convocatoria instanceof Convocatoria) {
                    $this->validarOrdenDesdeElCierre($validador, $convocatoria->postulacion_cierre_en);
                }
            },
        ];
    }

    public function textoComunicado(): string
    {
        return trim($this->string('texto_comunicado')->toString());
    }

    public function version(): int
    {
        return $this->integer('version');
    }
}
