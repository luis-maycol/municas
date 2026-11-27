<?php

namespace App\Http\Requests\Rrhh;

use App\Enums\TipoDocumento;
use App\Models\Convocatoria;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Pedido de URL de subida de un PDF (FR-015, R-67): tipo, nombre visible y tamaño declarado.
 * El tamaño real lo comprueba `VerificarDocumento`.
 */
class IniciarSubidaRequest extends FormRequest
{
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
            'tipo' => ['required', Rule::enum(TipoDocumento::class)],
            'nombre' => ['required', 'string', 'max:150'],
            'tamano_bytes' => ['required', 'integer', 'min:1', 'max:'.(int) config('municas.documento_max_bytes')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $megas = intdiv((int) config('municas.documento_max_bytes'), 1048576);

        return [
            'tamano_bytes.max' => "El archivo supera el tamaño máximo de {$megas} MB.",
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['tipo' => 'tipo de documento', 'nombre' => 'nombre del documento', 'tamano_bytes' => 'tamaño del archivo'];
    }

    public function tipo(): TipoDocumento
    {
        return TipoDocumento::from($this->string('tipo')->toString());
    }
}
