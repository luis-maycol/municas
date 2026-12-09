<?php

namespace App\Http\Requests\Evaluacion;

use App\Models\Convocatoria;
use App\Models\Evaluacion;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Pedido de declarar desierta la convocatoria (FR-036): solo RRHH, con el motivo (obligatorio,
 * hasta 1 000 caracteres) y la `version` de la convocatoria que vio en pantalla.
 */
class DeclararDesiertaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $convocatoria = $this->route('convocatoria');

        return $convocatoria instanceof Convocatoria
            && Gate::allows('gestionar', [Evaluacion::class, $convocatoria]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'motivo' => ['required', 'string', 'max:1000'],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motivo.required' => 'El motivo es obligatorio: queda publicado en el comunicado de la convocatoria.',
            'motivo.max' => 'El motivo no puede pasar de 1 000 caracteres.',
        ];
    }

    public function motivo(): string
    {
        return (string) $this->validated('motivo');
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }
}
