<?php

namespace App\Http\Requests\Rrhh;

use App\Enums\GrupoRequisito;
use App\Http\Requests\Rrhh\Concerns\ConFeDeErratas;
use App\Models\Convocatoria;
use App\Services\FormatoDeSoles;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Un puesto con sus requisitos (FR-002, FR-003). La remuneración llega en soles, con coma o
 * punto decimal y a lo sumo dos decimales, y se convierte a céntimos sin `float` (R-21). Los
 * requisitos llegan en el orden en que se muestran; los que traen `id` conservan su identidad.
 *
 * @phpstan-type RequisitoDelFormulario array{id: int|null, grupo: GrupoRequisito, descripcion: string}
 * @phpstan-type DatosDePuesto array{cargo: string, unidad_organica: string, plazas: int, remuneracion_centimos: int, lugar_prestacion: string, duracion_contrato: string}
 */
class GuardarPuestoRequest extends FormRequest
{
    use ConFeDeErratas;

    public function authorize(): bool
    {
        $convocatoria = $this->route('convocatoria');

        return $convocatoria instanceof Convocatoria && ($this->user()?->can('update', $convocatoria) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $remuneracion = $this->input('remuneracion');

        if (is_string($remuneracion) || is_int($remuneracion)) {
            $this->merge(['remuneracion' => str_replace(',', '.', (string) preg_replace('/\s+/u', '', (string) $remuneracion))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'cargo' => ['required', 'string', 'max:150'],
            'unidad_organica' => ['required', 'string', 'max:150'],
            'plazas' => ['required', 'integer', 'between:1,99'],
            'remuneracion' => ['required', 'string', 'regex:/^\d{1,7}(\.\d{1,2})?$/', $this->mayorQueCero(...)],
            'lugar_prestacion' => ['required', 'string', 'max:200'],
            'duracion_contrato' => ['required', 'string', 'max:150'],
            'requisitos' => ['required', 'array', 'min:1', 'max:100'],
            'requisitos.*' => ['array:id,grupo,descripcion'],
            'requisitos.*.id' => ['nullable', 'integer', 'distinct'],
            'requisitos.*.grupo' => ['required', Rule::enum(GrupoRequisito::class)],
            'requisitos.*.descripcion' => ['required', 'string', 'max:500'],
            'version' => ['required', 'integer', 'min:1'],
            ...$this->reglasDeFeDeErratas(),
        ];
    }

    /**
     * Al menos un requisito de formación académica (FR-003).
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validador): void {
                if ($validador->errors()->has('requisitos') || $validador->errors()->has('requisitos.*')) {
                    return;
                }

                $grupos = array_column((array) $this->input('requisitos', []), 'grupo');

                if (! in_array(GrupoRequisito::Formacion->value, $grupos, true)) {
                    $validador->errors()->add('requisitos', 'Falta al menos un requisito de formación académica.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'cargo' => 'cargo',
            'unidad_organica' => 'órgano o unidad orgánica',
            'plazas' => 'número de plazas',
            'remuneracion' => 'remuneración mensual',
            'lugar_prestacion' => 'lugar de prestación del servicio',
            'duracion_contrato' => 'duración del contrato',
            'requisitos' => 'requisitos',
            'requisitos.*.grupo' => 'grupo del requisito',
            'requisitos.*.descripcion' => 'descripción del requisito',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'plazas.between' => 'El número de plazas debe ser un entero de 1 a 99.',
            'remuneracion.regex' => 'La remuneración va en soles, con a lo sumo dos decimales (por ejemplo, 2500.50).',
            'requisitos.required' => 'Falta al menos un requisito de formación académica.',
            'requisitos.min' => 'Falta al menos un requisito de formación académica.',
        ];
    }

    /**
     * @return DatosDePuesto
     */
    public function datos(): array
    {
        return [
            'cargo' => $this->string('cargo')->toString(),
            'unidad_organica' => $this->string('unidad_organica')->toString(),
            'plazas' => $this->integer('plazas'),
            'remuneracion_centimos' => FormatoDeSoles::aCentimos($this->string('remuneracion')->toString()),
            'lugar_prestacion' => $this->string('lugar_prestacion')->toString(),
            'duracion_contrato' => $this->string('duracion_contrato')->toString(),
        ];
    }

    /**
     * @return list<RequisitoDelFormulario>
     */
    public function requisitos(): array
    {
        /** @var list<array{id?: int|string|null, grupo: string, descripcion: string}> $requisitos */
        $requisitos = array_values((array) $this->validated('requisitos'));

        return array_map(fn (array $requisito): array => [
            'id' => isset($requisito['id']) ? (int) $requisito['id'] : null,
            'grupo' => GrupoRequisito::from($requisito['grupo']),
            'descripcion' => $requisito['descripcion'],
        ], $requisitos);
    }

    public function version(): int
    {
        return $this->integer('version');
    }

    /**
     * @param  Closure(string): void  $fallar
     */
    private function mayorQueCero(string $atributo, mixed $valor, Closure $fallar): void
    {
        if (is_string($valor) && preg_match('/^\d{1,7}(\.\d{1,2})?$/', $valor) === 1 && FormatoDeSoles::aCentimos($valor) <= 0) {
            $fallar('La remuneración mensual debe ser mayor que cero.');
        }
    }
}
