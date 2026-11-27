<?php

namespace App\Http\Requests\Rrhh;

use App\Http\Requests\Rrhh\Concerns\ConFeDeErratas;
use App\Models\Convocatoria;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Cambio sobre una convocatoria que solo necesita la `version` que leyó el formulario (R-66)
 * y, si está publicada, la fe de erratas, como quitar un puesto. Lo autoriza la Policy de la convocatoria.
 */
class CambioDeConvocatoriaRequest extends FormRequest
{
    use ConFeDeErratas;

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
            ...$this->reglasDeFeDeErratas(),
        ];
    }

    public function version(): int
    {
        return $this->integer('version');
    }
}
