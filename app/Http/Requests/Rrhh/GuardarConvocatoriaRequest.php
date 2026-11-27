<?php

namespace App\Http\Requests\Rrhh;

use App\Http\Requests\Rrhh\Concerns\ConFeDeErratas;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Datos de la convocatoria (FR-001, FR-012). Al crear llegan solo el código y el objeto; al
 * editar, también las bonificaciones y la `version` que leyó el formulario (R-66). El código
 * es único en la municipalidad: se comprueba con el Global Scope y el `UNIQUE` de la BD lo
 * garantiza ante envíos simultáneos.
 */
class GuardarConvocatoriaRequest extends FormRequest
{
    use ConFeDeErratas;

    public const string CODIGO_REPETIDO = 'Ya existe una convocatoria con este código en la municipalidad. Se necesita un código distinto.';

    public function authorize(): bool
    {
        $convocatoria = $this->convocatoria();
        $usuario = $this->user();

        if ($usuario === null) {
            return false;
        }

        if ($convocatoria instanceof Convocatoria) {
            return $usuario->can('update', $convocatoria);
        }

        $municipalidad = $this->route('municipalidad');

        return $municipalidad instanceof Municipalidad && $usuario->can('create', [Convocatoria::class, $municipalidad]);
    }

    protected function prepareForValidation(): void
    {
        $codigo = $this->input('codigo');

        if (is_string($codigo)) {
            $this->merge(['codigo' => trim($codigo)]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $editando = $this->convocatoria() instanceof Convocatoria;

        return [
            'codigo' => ['required', 'string', 'max:60', $this->codigoUnico(...)],
            'objeto' => ['required', 'string', 'max:1000'],
            'bonificacion_discapacidad' => $editando ? ['required', 'boolean'] : ['exclude'],
            'bonificacion_ffaa' => $editando ? ['required', 'boolean'] : ['exclude'],
            'version' => $editando ? ['required', 'integer', 'min:1'] : ['exclude'],
            ...$editando ? $this->reglasDeFeDeErratas() : ['fe_de_erratas' => ['exclude']],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'codigo' => 'código',
            'objeto' => 'objeto',
            'bonificacion_discapacidad' => 'bonificación por discapacidad',
            'bonificacion_ffaa' => 'bonificación por licenciado de las Fuerzas Armadas',
        ];
    }

    /**
     * @return array{codigo: string, objeto: string, bonificacion_discapacidad?: bool, bonificacion_ffaa?: bool}
     */
    public function datos(): array
    {
        $datos = [
            'codigo' => $this->string('codigo')->toString(),
            'objeto' => $this->string('objeto')->toString(),
        ];

        if ($this->convocatoria() instanceof Convocatoria) {
            $datos['bonificacion_discapacidad'] = $this->boolean('bonificacion_discapacidad');
            $datos['bonificacion_ffaa'] = $this->boolean('bonificacion_ffaa');
        }

        return $datos;
    }

    public function version(): int
    {
        return $this->integer('version');
    }

    private function convocatoria(): ?Convocatoria
    {
        $convocatoria = $this->route('convocatoria');

        return $convocatoria instanceof Convocatoria ? $convocatoria : null;
    }

    /**
     * @param  Closure(string): void  $fallar
     */
    private function codigoUnico(string $atributo, mixed $valor, Closure $fallar): void
    {
        $repetido = Convocatoria::query()
            ->useWritePdo()
            ->where('codigo', $valor)
            ->when($this->convocatoria(), fn ($consulta, Convocatoria $convocatoria) => $consulta->whereKeyNot($convocatoria->id))
            ->exists();

        if ($repetido) {
            $fallar(self::CODIGO_REPETIDO);
        }
    }
}
