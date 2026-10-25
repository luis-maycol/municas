<?php

namespace App\Http\Requests\Rrhh;

use App\Models\Municipalidad;
use App\Models\User;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * RRHH invita a un usuario de personal de su municipalidad (FR-008, FR-011a). El límite del
 * plan no se valida aquí: lo decide `CrearUsuarioDeMunicipalidad` con la fila bloqueada.
 */
class CrearUsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        $municipalidad = $this->route('municipalidad');

        return $municipalidad instanceof Municipalidad
            && ($this->user()?->can('create', [User::class, $municipalidad]) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge(['email' => Str::lower(trim($email))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'rol' => ['required', 'string', Rule::in(['rrhh', 'evaluador'])],
        ];
    }

    /**
     * El correo no puede tener una invitación `pendiente` vigente en ninguna municipalidad
     * (misma regla que `RegistrarMunicipalidadRequest`). Se comprueba aquí y no en `rules()`
     * para dar su propio mensaje: `unique:users` y esta comparten la clave de mensaje
     * `unique`. La vigencia usa la hora de la BD (Principio II).
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validador): void {
                if ($validador->errors()->has('email')) {
                    return;
                }

                $sinPendiente = validator(
                    ['email' => $this->input('email')],
                    ['email' => [
                        Rule::unique('invitaciones', 'email')->where(
                            fn ($consulta) => $consulta
                                ->where('estado', 'pendiente')
                                ->where('vence_en', '>', app(RelojDeBaseDeDatos::class)->expresionAhora()),
                        ),
                    ]],
                );

                if ($sinPendiente->fails()) {
                    $validador->errors()->add('email', 'El correo ya tiene una invitación pendiente.');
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
            'nombre' => 'nombre',
            'email' => 'correo',
            'rol' => 'rol',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'Ya existe una cuenta con ese correo.',
            'rol.in' => 'El rol debe ser Recursos Humanos o Evaluador.',
        ];
    }
}
