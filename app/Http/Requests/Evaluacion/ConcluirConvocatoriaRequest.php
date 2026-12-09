<?php

namespace App\Http\Requests\Evaluacion;

use App\Models\Convocatoria;
use App\Models\Evaluacion;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Pedido de concluir la convocatoria (FR-035): solo RRHH, con la `version` de la convocatoria que
 * vio en pantalla. Las comprobaciones de fondo las hace `ConcluirConvocatoria` dentro del candado.
 */
class ConcluirConvocatoriaRequest extends FormRequest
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
            'version' => ['required', 'integer', 'min:1'],
        ];
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }
}
