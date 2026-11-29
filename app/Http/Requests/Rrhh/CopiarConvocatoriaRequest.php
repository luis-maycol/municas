<?php

namespace App\Http\Requests\Rrhh;

use App\Models\Convocatoria;
use App\Models\Municipalidad;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Código de la convocatoria nueva que se crea a partir de otra (FR-028): las mismas reglas que
 * `GuardarConvocatoriaRequest` (obligatorio, hasta 60 caracteres, único en la municipalidad
 * con el Global Scope). El origen ya se resolvió con el Global Scope: uno ajeno es 404.
 */
class CopiarConvocatoriaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $municipalidad = $this->route('municipalidad');
        $origen = $this->route('convocatoria');
        $usuario = $this->user();

        return $usuario !== null
            && $municipalidad instanceof Municipalidad
            && $origen instanceof Convocatoria
            && $usuario->can('view', $origen)
            && $usuario->can('create', [Convocatoria::class, $municipalidad]);
    }

    protected function prepareForValidation(): void
    {
        $codigo = $this->input('codigo');

        if (is_string($codigo)) {
            $this->merge(['codigo' => trim($codigo)]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'codigo' => ['required', 'string', 'max:60', function (string $atributo, mixed $valor, Closure $fallar): void {
                if (Convocatoria::query()->useWritePdo()->where('codigo', $valor)->exists()) {
                    $fallar(GuardarConvocatoriaRequest::CODIGO_REPETIDO);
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
            'codigo.required' => 'Falta el código de la convocatoria.',
            'codigo.max' => 'El código puede tener hasta 60 caracteres.',
        ];
    }

    public function codigo(): string
    {
        return $this->string('codigo')->toString();
    }
}
