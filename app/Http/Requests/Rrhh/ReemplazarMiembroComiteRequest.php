<?php

namespace App\Http\Requests\Rrhh;

use App\Enums\CargoComite;
use App\Models\Convocatoria;
use App\Rules\PersonalActivo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Reemplazo de un miembro del comité después de publicar, con una nueva resolución (FR-014,
 * R-75).
 */
class ReemplazarMiembroComiteRequest extends FormRequest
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
            'cargo' => ['required', Rule::enum(CargoComite::class)],
            'user_id' => ['required', 'integer', new PersonalActivo],
            'resolucion_numero' => ['required', 'string', 'max:80'],
            'resolucion_fecha' => ['required', 'date_format:Y-m-d'],
            'version' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'cargo' => 'cargo',
            'user_id' => 'persona',
            'resolucion_numero' => 'número de resolución',
            'resolucion_fecha' => 'fecha de la resolución',
        ];
    }

    public function cargo(): CargoComite
    {
        return CargoComite::from($this->string('cargo')->toString());
    }

    public function version(): int
    {
        return $this->integer('version');
    }
}
