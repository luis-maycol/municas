<?php

namespace App\Http\Requests\Rrhh\Concerns;

/**
 * Campo opcional de fe de erratas de los formularios que editan una convocatoria (FR-006,
 * R-73). Es obligatorio solo si la convocatoria ya está publicada: lo decide la guarda en la
 * BD (`GuardaDeConvocatoria`), no el formulario.
 */
trait ConFeDeErratas
{
    /**
     * @return array<string, list<string>>
     */
    protected function reglasDeFeDeErratas(): array
    {
        return ['fe_de_erratas' => ['nullable', 'string', 'max:5000']];
    }

    public function feDeErratas(): ?string
    {
        $texto = $this->input('fe_de_erratas');

        return is_string($texto) && trim($texto) !== '' ? $texto : null;
    }
}
