<?php

namespace App\Http\Requests;

use App\Concerns\PasswordValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Activación de una invitación (FR-007, FR-014d). Solo se valida la contraseña: el correo
 * queda fijado por la invitación y cualquier `email` enviado se ignora, porque no forma
 * parte de `validated()`.
 */
class AceptarInvitacionRequest extends FormRequest
{
    use PasswordValidationRules;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'password' => $this->passwordRules(),
        ];
    }
}
