<?php

namespace App\Http\Requests\Evaluacion;

use App\Enums\TipoBonificacion;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use App\Models\Postulacion;
use App\Models\Requisito;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Marcas por requisito y decisión de las bonificaciones de una postulación (FR-005, FR-007).
 * Se puede guardar a medias. `version` es la que vio el miembro (nula si aún no hay evaluación,
 * FR-039); la vigencia del comité y la ventana las vuelve a comprobar la acción dentro del candado.
 */
class GuardarEvaluacionCurricularRequest extends FormRequest
{
    public function authorize(): bool
    {
        $convocatoria = $this->route('convocatoria');

        return $convocatoria instanceof Convocatoria
            && Gate::allows('evaluar', [Evaluacion::class, $convocatoria]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'version' => ['nullable', 'integer', 'min:1'],
            'marcas' => ['present', 'array'],
            'marcas.*.requisito_id' => ['required', 'integer', 'distinct'],
            'marcas.*.cumple' => ['required', 'boolean'],
            'marcas.*.observacion' => ['nullable', 'string', 'max:1000', 'required_if:marcas.*.cumple,false,0'],
            'bonificaciones' => ['nullable', 'array', 'max:'.count(TipoBonificacion::cases())],
            'bonificaciones.*.tipo' => ['required', Rule::enum(TipoBonificacion::class), 'distinct'],
            'bonificaciones.*.aceptada' => ['required', 'boolean'],
            'bonificaciones.*.observacion' => ['nullable', 'string', 'max:1000', 'required_if:bonificaciones.*.aceptada,false,0'],
            'reclamo_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'marcas.*.observacion.required_if' => 'Explica por qué este requisito no se cumple.',
            'marcas.*.observacion.max' => 'La observación no puede pasar de 1 000 caracteres.',
            'marcas.*.requisito_id.distinct' => 'Cada requisito se marca una sola vez.',
            'bonificaciones.*.observacion.required_if' => 'Explica por qué no se acepta la bonificación.',
            'bonificaciones.*.observacion.max' => 'La observación no puede pasar de 1 000 caracteres.',
            'bonificaciones.*.tipo.distinct' => 'Cada bonificación se decide una sola vez.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validador): void {
            if ($validador->errors()->isNotEmpty()) {
                return;
            }

            $this->requisitosDelPuesto($validador);
            $this->bonificacionesDeclaradas($validador);
        }];
    }

    /**
     * @return list<array{requisito_id: int, cumple: bool, observacion: string|null}>
     */
    public function marcas(): array
    {
        return array_values(array_map(fn (array $marca): array => [
            'requisito_id' => (int) $marca['requisito_id'],
            'cumple' => (bool) $marca['cumple'],
            'observacion' => $this->texto($marca['observacion'] ?? null),
        ], (array) $this->validated('marcas', [])));
    }

    /**
     * @return list<array{tipo: TipoBonificacion, aceptada: bool, observacion: string|null}>
     */
    public function bonificaciones(): array
    {
        return array_values(array_map(fn (array $decision): array => [
            'tipo' => TipoBonificacion::from((string) $decision['tipo']),
            'aceptada' => (bool) $decision['aceptada'],
            'observacion' => $this->texto($decision['observacion'] ?? null),
        ], (array) $this->validated('bonificaciones', [])));
    }

    public function version(): ?int
    {
        $version = $this->validated('version');

        return $version === null ? null : (int) $version;
    }

    public function reclamoId(): ?int
    {
        $reclamo = $this->validated('reclamo_id');

        return $reclamo === null ? null : (int) $reclamo;
    }

    private function texto(mixed $valor): ?string
    {
        $texto = is_string($valor) ? trim($valor) : '';

        return $texto === '' ? null : $texto;
    }

    private function requisitosDelPuesto(Validator $validador): void
    {
        $postulacion = $this->route('postulacion');
        $permitidos = $postulacion instanceof Postulacion
            ? Requisito::query()->where('puesto_id', $postulacion->puesto_vigente_id)->useWritePdo()->pluck('id')->all()
            : [];

        foreach ((array) $this->input('marcas', []) as $indice => $marca) {
            if (! in_array((int) $marca['requisito_id'], $permitidos, true)) {
                $validador->errors()->add("marcas.{$indice}.requisito_id", 'Este requisito no es del puesto de la postulación.');
            }
        }
    }

    /**
     * Una bonificación solo se decide si la postulación la declaró; una declarada que la
     * convocatoria no tiene activa se ignora en la acción (FR-007).
     */
    private function bonificacionesDeclaradas(Validator $validador): void
    {
        $postulacion = $this->route('postulacion');
        $version = $postulacion instanceof Postulacion ? $postulacion->versionVigente()->useWritePdo()->first() : null;

        foreach ((array) $this->input('bonificaciones', []) as $indice => $decision) {
            $declarada = match ((string) $decision['tipo']) {
                TipoBonificacion::Discapacidad->value => $version?->bonificacion_discapacidad,
                TipoBonificacion::Ffaa->value => $version?->bonificacion_ffaa,
                default => false,
            };

            if ($declarada !== true) {
                $validador->errors()->add("bonificaciones.{$indice}.tipo", 'El postulante no declaró esta bonificación.');
            }
        }
    }
}
