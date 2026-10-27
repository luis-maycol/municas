<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * DNI peruano: exactamente 8 dígitos (FR-010).
 */
class Dni implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^[0-9]{8}$/D', $value) !== 1) {
            $fail('El DNI debe tener exactamente 8 dígitos numéricos.');
        }
    }
}
