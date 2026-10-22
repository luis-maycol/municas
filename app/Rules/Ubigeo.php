<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Código de ubigeo (INEI): exactamente 6 dígitos.
 */
class Ubigeo implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^\d{6}$/', $value) !== 1) {
            $fail('El ubigeo debe tener exactamente 6 dígitos numéricos.');
        }
    }
}
