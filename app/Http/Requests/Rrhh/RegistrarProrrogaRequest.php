<?php

namespace App\Http\Requests\Rrhh;

use App\Enums\EstadoDocumento;
use App\Enums\TipoDocumento;
use App\Http\Requests\Rrhh\Concerns\ConEtapasPosteriores;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Services\CronogramaDeLima;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Prórroga del cierre de la postulación (FR-022 a FR-024, R-74). El cierre nuevo se escribe
 * como el último minuto incluido en hora de Lima y se guarda el minuto siguiente, igual que en
 * el cronograma (R-63). El sustento es un PDF ya verificado de tipo «Sustento de prórroga» de
 * esta convocatoria, buscado con el Global Scope. Que el cierre nuevo sea posterior al vigente
 * y a la hora actual lo decide la BD en `RegistrarProrroga`.
 */
class RegistrarProrrogaRequest extends FormRequest
{
    use ConEtapasPosteriores;

    public const string SIN_SUSTENTO = 'Hay que adjuntar el sustento de la prórroga en PDF, ya verificado.';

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
            'cierre_nuevo' => ['required', 'string', 'date_format:'.CronogramaDeLima::FORMATO],
            'motivo' => ['required', 'string', 'max:1000'],
            'documento_id' => ['required', 'integer', function (string $atributo, mixed $valor, Closure $fallar): void {
                if ($this->sustento() === null) {
                    $fallar(self::SIN_SUSTENTO);
                }
            }],
            ...$this->reglasDeEtapasPosteriores(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cierre_nuevo.required' => 'Falta el cierre nuevo de la postulación.',
            'cierre_nuevo.date_format' => GuardarCronogramaRequest::FORMATO_INVALIDO,
            'cierre_nuevo.string' => GuardarCronogramaRequest::FORMATO_INVALIDO,
            'motivo.required' => 'Falta el motivo de la prórroga.',
            'motivo.max' => 'El motivo puede tener hasta 1 000 caracteres.',
            'documento_id.required' => self::SIN_SUSTENTO,
            'documento_id.integer' => self::SIN_SUSTENTO,
            ...$this->mensajesDeEtapasPosteriores(),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validador): void {
                if (! $validador->errors()->has('cierre_nuevo')) {
                    $this->validarOrdenDesdeElCierre($validador, $this->cierreNuevo());
                }
            },
        ];
    }

    public function cierreNuevo(): ?CarbonImmutable
    {
        $valor = $this->input('cierre_nuevo');

        return is_string($valor) ? app(CronogramaDeLima::class)->aUtc('postulacion_cierre_en', $valor) : null;
    }

    public function motivo(): string
    {
        return trim($this->string('motivo')->toString());
    }

    /**
     * Sustento verificado y vigente de la convocatoria; nulo si no lo es o es de otra.
     */
    public function sustento(): ?DocumentoConvocatoria
    {
        $convocatoria = $this->route('convocatoria');
        $id = $this->input('documento_id');

        if (! $convocatoria instanceof Convocatoria || ! is_numeric($id)) {
            return null;
        }

        return DocumentoConvocatoria::query()
            ->whereKey((int) $id)
            ->where('convocatoria_id', $convocatoria->id)
            ->where('tipo', TipoDocumento::SustentoProrroga)
            ->where('estado', EstadoDocumento::Verificado)
            ->whereNull('reemplazado_en')
            ->first();
    }

    public function version(): int
    {
        return $this->integer('version');
    }
}
