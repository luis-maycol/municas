<?php

namespace App\Http\Requests\Reclamos;

use App\Models\Convocatoria;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Reclamo del postulante sobre una publicación (FR-030): la publicación y el texto, de 1 a 3 000
 * caracteres. El plazo, el derecho a reclamar y la vigencia de la publicación los decide
 * `RegistrarReclamo` con la hora de la BD; el dueño, `ReclamoPolicy`. El texto es libre y se
 * muestra siempre como texto plano.
 */
class PresentarReclamoRequest extends FormRequest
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
            'publicacion_id' => ['required', 'integer'],
            'texto' => ['required', 'string', 'max:3000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'texto.required' => 'El texto del reclamo es obligatorio.',
            'texto.max' => 'El reclamo no puede pasar de 3 000 caracteres.',
        ];
    }

    public function publicacionId(): int
    {
        return (int) $this->validated('publicacion_id');
    }

    public function texto(): string
    {
        return trim((string) $this->validated('texto'));
    }
}
