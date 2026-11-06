<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Crypt;

/**
 * Formulario público de solicitud de demo (FR-017, FR-019, R-26). El anti-spam se evalúa
 * **antes** de validar: un envío automatizado no recibe errores de campo que lo delaten, y el
 * controlador le responde igual que a uno válido sin guardar nada.
 */
class SolicitarDemoRequest extends FormRequest
{
    private ?bool $automatizada = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Sin validar si es automatizada: el controlador la descarta en silencio.
     */
    public function validateResolved(): void
    {
        if ($this->esAutomatizada()) {
            return;
        }

        parent::validateResolved();
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('correo')) {
            $this->merge(['correo' => mb_strtolower(trim($this->string('correo')->value()))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:150'],
            'cargo' => ['required', 'string', 'max:100'],
            'municipalidad_declarada' => ['required', 'string', 'max:200'],
            'correo' => ['required', 'string', 'email', 'max:255'],
            'celular' => ['nullable', 'string', 'regex:/^9\d{8}$/D'],
            'mensaje' => ['required', 'string', 'max:2000'],
            'acepta_politica' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'Escribe tu nombre.',
            'nombre.max' => 'El nombre no puede superar los 150 caracteres.',
            'cargo.required' => 'Escribe tu cargo.',
            'cargo.max' => 'El cargo no puede superar los 100 caracteres.',
            'municipalidad_declarada.required' => 'Escribe el nombre de tu municipalidad.',
            'municipalidad_declarada.max' => 'El nombre de la municipalidad no puede superar los 200 caracteres.',
            'correo.required' => 'Escribe tu correo.',
            'correo.email' => 'Escribe un correo válido, por ejemplo nombre@muni.gob.pe.',
            'correo.max' => 'El correo no puede superar los 255 caracteres.',
            'celular.regex' => 'El celular debe tener 9 dígitos y empezar con 9.',
            'mensaje.required' => 'Cuéntanos qué necesitas.',
            'mensaje.max' => 'El mensaje no puede superar los 2000 caracteres.',
            'acepta_politica.accepted' => 'Para enviar la solicitud, acepta la política de privacidad.',
        ];
    }

    /**
     * Envío automatizado (FR-019): la trampa `sitio_web` trae texto, o la marca de carga falta,
     * no se puede descifrar o tiene menos de `demo_segundos_minimos`. La hora es la de PHP
     * (`REQUEST_TIME`): no es hora de negocio (R-26, como la inactividad de R-19).
     */
    public function esAutomatizada(): bool
    {
        return $this->automatizada ??= $this->trampaConTexto() || ! $this->marcaConTiempoSuficiente();
    }

    /**
     * Datos que se guardan de una solicitud válida.
     *
     * @return array{nombre: string, cargo: string, municipalidad_declarada: string, correo: string, celular: string|null, mensaje: string}
     */
    public function datos(): array
    {
        $celular = $this->input('celular');

        return [
            'nombre' => $this->string('nombre')->value(),
            'cargo' => $this->string('cargo')->value(),
            'municipalidad_declarada' => $this->string('municipalidad_declarada')->value(),
            'correo' => $this->string('correo')->value(),
            'celular' => is_string($celular) ? $celular : null,
            'mensaje' => $this->string('mensaje')->value(),
        ];
    }

    private function trampaConTexto(): bool
    {
        return trim($this->string('sitio_web')->value()) !== '';
    }

    private function marcaConTiempoSuficiente(): bool
    {
        $marca = $this->input('marca');

        if (! is_string($marca) || $marca === '') {
            return false;
        }

        try {
            $cargadaEn = Crypt::decryptString($marca);
        } catch (DecryptException) {
            return false;
        }

        if (preg_match('/^\d+$/D', $cargadaEn) !== 1) {
            return false;
        }

        $enviadaEn = (int) $this->server('REQUEST_TIME');

        return $enviadaEn - (int) $cargadaEn >= (int) config('municas.demo_segundos_minimos');
    }
}
