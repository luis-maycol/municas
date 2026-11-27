<?php

namespace App\Http\Requests\Rrhh;

use App\Enums\CargoComite;
use App\Models\Convocatoria;
use App\Rules\PersonalActivo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Comité de selección de un borrador (FR-013): presidente, secretario y vocal obligatorios,
 * representante del área usuaria opcional, todos del personal activo y distintos, con el número
 * y la fecha de la resolución de gerencia municipal que lo aprueba.
 */
class GuardarComiteRequest extends FormRequest
{
    /** Campo del formulario de cada cargo, en el orden en que se comprueba que sean distintos. */
    public const array CAMPOS = [
        'presidente_id' => CargoComite::Presidente,
        'secretario_id' => CargoComite::Secretario,
        'vocal_id' => CargoComite::Vocal,
        'representante_id' => CargoComite::RepresentanteAreaUsuaria,
    ];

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
            'presidente_id' => ['required', 'integer', new PersonalActivo],
            'secretario_id' => ['required', 'integer', new PersonalActivo],
            'vocal_id' => ['required', 'integer', new PersonalActivo],
            'representante_id' => ['nullable', 'integer', new PersonalActivo],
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
            'presidente_id' => 'presidente',
            'secretario_id' => 'secretario',
            'vocal_id' => 'vocal',
            'representante_id' => 'representante del área usuaria',
            'resolucion_numero' => 'número de resolución',
            'resolucion_fecha' => 'fecha de la resolución',
        ];
    }

    /**
     * Una persona no ocupa dos cargos (FR-013).
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validador): void {
                $vistos = [];

                foreach (array_keys(self::CAMPOS) as $campo) {
                    $id = $this->input($campo);

                    if ($id === null || $id === '' || $validador->errors()->has($campo)) {
                        continue;
                    }

                    if (in_array((int) $id, $vistos, true)) {
                        $validador->errors()->add($campo, 'Cada cargo del comité debe tener a una persona distinta.');
                    }

                    $vistos[] = (int) $id;
                }
            },
        ];
    }

    /**
     * @return array<string, int> id de usuario por cargo; sin representante si no se eligió
     */
    public function miembros(): array
    {
        $miembros = [];

        foreach (self::CAMPOS as $campo => $cargo) {
            if ($this->filled($campo)) {
                $miembros[$cargo->value] = $this->integer($campo);
            }
        }

        return $miembros;
    }

    public function version(): int
    {
        return $this->integer('version');
    }
}
