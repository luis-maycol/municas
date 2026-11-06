<?php

namespace App\Http\Requests\Admin;

use App\Models\Plan;
use App\Services\FormatoDeSoles;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Alta y edición de planes (FR-001, FR-003, FR-005, FR-008). Los límites son enteros ≥ 1 y
 * caben en un `unsigned int`. Los precios llegan en soles, con coma o punto decimal, y se
 * convierten a céntimos sin `float` (R-21). `visible`, `recomendado` y `orden` son opcionales:
 * si faltan (u `orden` llega vacío) en la edición, el plan conserva su valor.
 */
class GuardarPlanRequest extends FormRequest
{
    /** Campos de precio del formulario y su columna en céntimos. */
    public const PRECIOS = [
        'precio_mensual' => 'precio_mensual_centimos',
        'precio_trimestral' => 'precio_trimestral_centimos',
        'precio_anual' => 'precio_anual_centimos',
    ];

    public function authorize(): bool
    {
        $plan = $this->plan();
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $plan instanceof Plan ? $user->can('update', $plan) : $user->can('create', Plan::class);
    }

    /**
     * Coma decimal a punto y sin espacios: «1 680,50» ⇒ «1680.50».
     */
    protected function prepareForValidation(): void
    {
        foreach (array_keys(self::PRECIOS) as $campo) {
            $valor = $this->input($campo);

            if (is_string($valor)) {
                $this->merge([$campo => str_replace(',', '.', (string) preg_replace('/\s+/u', '', $valor))]);
            }
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $limite = ['required', 'integer', 'min:1', 'max:4294967295'];
        $precio = ['required', 'string', 'regex:/^\d{1,7}(\.\d{1,2})?$/', $this->mayorQueCero(...)];

        return [
            'nombre' => ['required', 'string', 'max:60', Rule::unique('planes', 'nombre')->ignore($this->plan())],
            'descripcion' => ['required', 'string', 'max:120'],
            'max_convocatorias_activas' => $limite,
            'max_usuarios' => $limite,
            'max_almacenamiento_mb' => $limite,
            'precio_mensual' => $precio,
            'precio_trimestral' => $precio,
            'precio_anual' => $precio,
            'visible' => ['sometimes', 'boolean'],
            'recomendado' => ['sometimes', 'boolean'],
            'orden' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:65535'],
            'version' => $this->plan() instanceof Plan ? ['required', 'integer', 'min:1'] : ['exclude'],
        ];
    }

    /**
     * Solo un plan visible puede ser el recomendado (FR-001a).
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validador): void {
                if ($validador->errors()->hasAny(['visible', 'recomendado'])) {
                    return;
                }

                $visible = $this->has('visible') ? $this->boolean('visible') : ($this->plan()->visible ?? true);

                if ($this->boolean('recomendado') && ! $visible) {
                    $validador->errors()->add('recomendado', 'Solo un plan visible puede ser el recomendado.');
                }
            },
        ];
    }

    /**
     * Datos validados para guardar, con los precios en céntimos. `visible`, `recomendado` y
     * `orden` solo aparecen si llegaron en la petición.
     *
     * @return array{nombre: string, descripcion: string, max_convocatorias_activas: int, max_usuarios: int, max_almacenamiento_mb: int, precio_mensual_centimos: int, precio_trimestral_centimos: int, precio_anual_centimos: int, visible?: bool, recomendado?: bool, orden?: int}
     */
    public function datos(): array
    {
        $datos = [
            'nombre' => $this->string('nombre')->toString(),
            'descripcion' => $this->string('descripcion')->toString(),
            'max_convocatorias_activas' => $this->integer('max_convocatorias_activas'),
            'max_usuarios' => $this->integer('max_usuarios'),
            'max_almacenamiento_mb' => $this->integer('max_almacenamiento_mb'),
            'precio_mensual_centimos' => FormatoDeSoles::aCentimos($this->string('precio_mensual')->toString()),
            'precio_trimestral_centimos' => FormatoDeSoles::aCentimos($this->string('precio_trimestral')->toString()),
            'precio_anual_centimos' => FormatoDeSoles::aCentimos($this->string('precio_anual')->toString()),
        ];

        foreach (['visible', 'recomendado'] as $campo) {
            if ($this->has($campo)) {
                $datos[$campo] = $this->boolean($campo);
            }
        }

        if ($this->filled('orden')) {
            $datos['orden'] = $this->integer('orden');
        }

        return $datos;
    }

    /**
     * Versión del plan que leyó el formulario (bloqueo optimista, FR-008).
     */
    public function version(): int
    {
        return $this->integer('version');
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nombre' => 'nombre del plan',
            'descripcion' => 'descripción',
            'max_convocatorias_activas' => 'máximo de convocatorias activas',
            'max_usuarios' => 'máximo de usuarios',
            'max_almacenamiento_mb' => 'máximo de almacenamiento (MB)',
            'precio_mensual' => 'precio mensual',
            'precio_trimestral' => 'precio trimestral',
            'precio_anual' => 'precio anual',
            'visible' => 'visible al público',
            'recomendado' => 'recomendado',
            'orden' => 'orden',
            'version' => 'versión del plan',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.unique' => 'Ya existe un plan con ese nombre.',
            'precio_mensual.regex' => 'El precio mensual debe ser un monto en soles sin signo, con a lo sumo dos decimales (por ejemplo, 1680.50).',
            'precio_trimestral.regex' => 'El precio trimestral debe ser un monto en soles sin signo, con a lo sumo dos decimales (por ejemplo, 1680.50).',
            'precio_anual.regex' => 'El precio anual debe ser un monto en soles sin signo, con a lo sumo dos decimales (por ejemplo, 1680.50).',
        ];
    }

    private function mayorQueCero(string $atributo, mixed $valor, Closure $fallar): void
    {
        if (is_string($valor) && preg_match('/^\d{1,7}(\.\d{1,2})?$/', $valor) === 1 && FormatoDeSoles::aCentimos($valor) === 0) {
            $fallar('El :attribute debe ser mayor que cero.');
        }
    }

    private function plan(): ?Plan
    {
        $plan = $this->route('plan');

        return $plan instanceof Plan ? $plan : null;
    }
}
