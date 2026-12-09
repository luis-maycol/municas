<?php

namespace App\Http\Requests\Evaluacion;

use App\Models\Convocatoria;
use App\Models\Evaluacion;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Pedido de URL de subida del escaneo firmado del acta (FR-021, R-105): nombre visible y tamaño
 * declarado, de hasta `acta_max_bytes`. El tamaño real lo comprueba `VerificarDocumento`.
 */
class IniciarEscaneoDeActaRequest extends FormRequest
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
            'nombre' => ['required', 'string', 'max:150'],
            'tamano_bytes' => ['required', 'integer', 'min:1', 'max:'.(int) config('municas.acta_max_bytes')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $megas = intdiv((int) config('municas.acta_max_bytes'), 1048576);

        return ['tamano_bytes.max' => "El escaneo supera el tamaño máximo de {$megas} MB."];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['nombre' => 'nombre del escaneo', 'tamano_bytes' => 'tamaño del archivo'];
    }
}
