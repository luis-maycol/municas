<?php

namespace App\Http\Requests\Postulacion;

use App\Models\Convocatoria;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Pedido de URL de subida de un sustento (FR-014, FR-016, R-86, R-87): el requisito de destino,
 * el nombre visible, el tamaño declarado (hasta `sustento_max_bytes`) y el SHA-256 que calculó el
 * navegador. El tamaño y la huella reales los comprueba `VerificarSustento`.
 */
class IniciarSubidaDeSustentoRequest extends FormRequest
{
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
            'requisito_id' => ['required', 'integer'],
            'nombre' => ['required', 'string', 'max:255'],
            'tamano_bytes' => ['required', 'integer', 'min:1', 'max:'.(int) config('municas.sustento_max_bytes')],
            'sha256' => ['required', 'string', 'regex:/^[0-9a-fA-F]{64}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $megas = intdiv((int) config('municas.sustento_max_bytes'), 1048576);

        return [
            'tamano_bytes.max' => "El archivo supera el tamaño máximo de {$megas} MB.",
            'sha256.regex' => 'La huella del archivo no es válida.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['requisito_id' => 'requisito', 'nombre' => 'nombre del archivo', 'tamano_bytes' => 'tamaño del archivo', 'sha256' => 'huella del archivo'];
    }
}
