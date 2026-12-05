<?php

namespace App\Http\Requests\Postulacion;

use App\Models\Convocatoria;
use App\Models\Postulante;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Respuesta a un requisito (FR-011 a FR-013): la declaración (hasta 1 000 caracteres) y las
 * entradas del perfil que la sustentan, que deben ser del postulante en sesión; una ajena
 * responde 422. `revision` es la que vio el postulante (R-85).
 */
class GuardarRespuestaRequest extends FormRequest
{
    /** Tope de entradas por requisito: un pedido más grande no es un uso real. */
    private const int MAXIMO_DE_ENTRADAS = 50;

    public function authorize(): bool
    {
        return $this->route('convocatoria') instanceof Convocatoria && $this->postulante() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'declaracion' => ['nullable', 'string', 'max:1000'],
            'formaciones' => ['array', 'max:'.self::MAXIMO_DE_ENTRADAS],
            'formaciones.*' => ['integer', 'distinct', $this->delPerfil('formaciones', 'La formación elegida no está en tu perfil.')],
            'experiencias' => ['array', 'max:'.self::MAXIMO_DE_ENTRADAS],
            'experiencias.*' => ['integer', 'distinct', $this->delPerfil('experiencias', 'La experiencia elegida no está en tu perfil.')],
            'revision' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['declaracion' => 'declaración', 'revision' => 'revisión'];
    }

    /**
     * IDs elegidos de esa lista del perfil.
     *
     * @return list<int>
     */
    public function entradas(string $campo): array
    {
        return array_values(array_map('intval', (array) $this->input($campo, [])));
    }

    /**
     * La entrada debe ser del postulante en sesión (se busca en su relación, R-82).
     */
    private function delPerfil(string $relacion, string $mensaje): Closure
    {
        return function (string $atributo, mixed $valor, Closure $fallar) use ($relacion, $mensaje): void {
            $postulante = $this->postulante();
            $existe = $postulante !== null && is_numeric($valor) && match ($relacion) {
                'formaciones' => $postulante->formaciones()->whereKey((int) $valor)->exists(),
                default => $postulante->experiencias()->whereKey((int) $valor)->exists(),
            };

            if (! $existe) {
                $fallar($mensaje);
            }
        };
    }

    private function postulante(): ?Postulante
    {
        $usuario = $this->user();

        return $usuario instanceof User ? $usuario->postulante : null;
    }
}
