<?php

namespace App\Http\Requests\Rrhh;

use App\Http\Requests\Rrhh\Concerns\ConFeDeErratas;
use App\Models\Convocatoria;
use App\Services\CronogramaDeLima;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Las 14 fechas del cronograma en hora de Lima (FR-007, FR-008, FR-010, R-63). En borrador
 * pueden faltar; las que llegan deben estar en orden, con un error en la etapa que lo rompe.
 * Los `CHECK` de `convocatorias` son la red de seguridad del mismo orden.
 */
class GuardarCronogramaRequest extends FormRequest
{
    use ConFeDeErratas;

    /**
     * Pares (anterior, posterior, mensaje en la posterior): dentro de cada etapa el fin debe ser
     * posterior al inicio; entre etapas, el inicio puede coincidir con el fin anterior.
     *
     * @var list<array{0: string, 1: string, 2: bool, 3: string}>
     */
    public const array ORDEN = [
        ['difusion_inicio_en', 'difusion_fin_en', true, 'La difusión en Talento Perú debe terminar después de empezar.'],
        ['postulacion_inicio_en', 'postulacion_cierre_en', true, 'La postulación debe terminar después de empezar.'],
        ['curricular_inicio_en', 'curricular_fin_en', true, 'La evaluación curricular debe terminar después de empezar.'],
        ['reclamos_inicio_en', 'reclamos_fin_en', true, 'La presentación de reclamos debe terminar después de empezar.'],
        ['absolucion_inicio_en', 'absolucion_fin_en', true, 'La absolución de reclamos debe terminar después de empezar.'],
        ['entrevista_inicio_en', 'entrevista_fin_en', true, 'La entrevista personal debe terminar después de empezar.'],
        ['difusion_fin_en', 'postulacion_inicio_en', false, 'La postulación debe empezar en o después del fin de la difusión en Talento Perú.'],
        ['postulacion_cierre_en', 'curricular_inicio_en', false, 'La evaluación curricular debe empezar en o después del cierre de la postulación.'],
        ['curricular_fin_en', 'resultados_curriculares_en', false, 'La publicación de resultados curriculares debe ser en o después del fin de la evaluación curricular.'],
        ['resultados_curriculares_en', 'reclamos_inicio_en', false, 'La presentación de reclamos debe empezar en o después de la publicación de resultados curriculares.'],
        ['reclamos_fin_en', 'absolucion_inicio_en', false, 'La absolución de reclamos debe empezar en o después del fin de la presentación de reclamos.'],
        ['absolucion_fin_en', 'entrevista_inicio_en', false, 'La entrevista personal debe empezar en o después del fin de la absolución de reclamos.'],
        ['entrevista_fin_en', 'resultados_finales_en', false, 'La publicación de resultados finales debe ser en o después del fin de la entrevista personal.'],
    ];

    public const string FORMATO_INVALIDO = 'La fecha y la hora van con el formato AAAA-MM-DDTHH:MM.';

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
        $reglas = ['version' => ['required', 'integer', 'min:1'], ...$this->reglasDeFeDeErratas()];

        foreach (Convocatoria::CRONOGRAMA as $campo) {
            $reglas[$campo] = ['nullable', 'string', 'date_format:'.CronogramaDeLima::FORMATO];
        }

        return $reglas;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $mensajes = [];

        foreach (Convocatoria::CRONOGRAMA as $campo) {
            $mensajes["{$campo}.date_format"] = self::FORMATO_INVALIDO;
            $mensajes["{$campo}.string"] = self::FORMATO_INVALIDO;
        }

        return $mensajes;
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            fn (Validator $validador) => self::validarOrden($validador, $this->fechas()),
        ];
    }

    /**
     * Agrega un error en la etapa posterior de cada par fuera de orden de `$fechas` (UTC, con
     * los fines ya guardados como el minuto siguiente). Los pares con una fecha ausente o ya
     * con error no se comparan. Lo reutilizan la prórroga y el cambio de etapas posteriores.
     *
     * @param  array<string, CarbonImmutable|null>  $fechas
     */
    public static function validarOrden(Validator $validador, array $fechas): void
    {
        foreach (self::ORDEN as [$anterior, $posterior, $estricto, $mensaje]) {
            $desde = $fechas[$anterior] ?? null;
            $hasta = $fechas[$posterior] ?? null;

            if ($desde === null || $hasta === null || $validador->errors()->hasAny([$anterior, $posterior])) {
                continue;
            }

            if ($estricto ? $hasta->lessThanOrEqualTo($desde) : $hasta->lessThan($desde)) {
                $validador->errors()->add($posterior, $mensaje);
            }
        }
    }

    /**
     * Las 14 fechas en UTC, con los fines de plazo ya pasados al minuto siguiente. Las vacías o
     * mal escritas quedan nulas (las mal escritas ya tienen su error).
     *
     * @return array<string, CarbonImmutable|null>
     */
    public function fechas(): array
    {
        $cronograma = app(CronogramaDeLima::class);
        $fechas = [];

        foreach (Convocatoria::CRONOGRAMA as $campo) {
            $valor = $this->input($campo);
            $fechas[$campo] = is_string($valor) && $valor !== '' ? $cronograma->aUtc($campo, $valor) : null;
        }

        return $fechas;
    }

    public function version(): int
    {
        return $this->integer('version');
    }
}
