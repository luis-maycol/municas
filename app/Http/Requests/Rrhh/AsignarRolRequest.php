<?php

namespace App\Http\Requests\Rrhh;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cambio de rol de un usuario de personal entre `rrhh` y `evaluador` (FR-008). La regla del
 * último administrador la aplica `AsignarRol` con las filas bloqueadas.
 */
class AsignarRolRequest extends FormRequest
{
    public function authorize(): bool
    {
        $usuario = $this->route('usuario');

        return $usuario instanceof User && ($this->user()?->can('update', $usuario) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'rol' => ['required', 'string', Rule::in(['rrhh', 'evaluador'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rol.in' => 'El rol debe ser Recursos Humanos o Evaluador.',
        ];
    }
}
