<?php

namespace App\Http\Requests\Postulacion;

use App\Models\Convocatoria;
use App\Models\Puesto;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Elección del puesto al iniciar la postulación (FR-001, FR-006, R-83): debe ser uno de los
 * puestos de la convocatoria de la ruta. Se busca por la relación de esa convocatoria, nunca de
 * forma suelta (R-82).
 */
class IniciarPostulacionRequest extends FormRequest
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
            'puesto_id' => ['required', 'integer', function (string $atributo, mixed $valor, Closure $fallar): void {
                if ($this->puesto() === null) {
                    $fallar('Elige uno de los puestos de esta convocatoria.');
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['puesto_id' => 'puesto'];
    }

    /**
     * El puesto elegido, si es de la convocatoria de la ruta.
     */
    public function puesto(): ?Puesto
    {
        $convocatoria = $this->route('convocatoria');

        if (! $convocatoria instanceof Convocatoria || ! is_numeric($this->input('puesto_id'))) {
            return null;
        }

        return $convocatoria->puestos()->whereKey($this->integer('puesto_id'))->first();
    }
}
