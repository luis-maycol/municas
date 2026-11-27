<?php

namespace App\Http\Requests\Rrhh;

use App\Http\Requests\Rrhh\Concerns\ConFeDeErratas;
use App\Models\Convocatoria;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Confirmación de un archivo ya subido (FR-015): el documento vigente que reemplaza, si lo hay,
 * y la fe de erratas si la convocatoria está publicada (FR-006).
 */
class ConfirmarSubidaRequest extends FormRequest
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
            'reemplaza_id' => ['nullable', 'integer'],
            ...$this->reglasDeFeDeErratas(),
        ];
    }

    public function reemplazaId(): ?int
    {
        return $this->filled('reemplaza_id') ? $this->integer('reemplaza_id') : null;
    }
}
