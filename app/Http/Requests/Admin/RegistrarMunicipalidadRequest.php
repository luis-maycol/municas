<?php

namespace App\Http\Requests\Admin;

use App\Enums\PeriodoContratado;
use App\Enums\TipoMunicipalidad;
use App\Models\Municipalidad;
use App\Rules\ProvinciaDeUbigeo;
use App\Rules\Ruc;
use App\Rules\SlugMunicipalidad;
use App\Rules\Ubigeo;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Alta de municipalidad con su primer administrador RRHH (FR-001, FR-001a, FR-002, FR-002a).
 * Las reglas `Ruc`, `Ubigeo` y `SlugMunicipalidad` no se ejecutan con un valor vacío, por eso
 * cada campo lleva también `required`.
 */
class RegistrarMunicipalidadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Municipalidad::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('admin_email');

        if (is_string($email)) {
            $this->merge(['admin_email' => Str::lower(trim($email))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'razon_social' => ['required', 'string', 'max:200'],
            'ruc' => ['required', 'string', new Ruc, 'unique:municipalidades,ruc'],
            'ubigeo' => ['required', 'string', new Ubigeo, new ProvinciaDeUbigeo],
            'tipo' => ['required', Rule::enum(TipoMunicipalidad::class)],
            'slug' => ['required', 'string', new SlugMunicipalidad, 'unique:municipalidades,slug'],
            // Máximo 1 MB y 2000 × 2000 px: el logo se sirve tal cual, sin imágenes pesadas.
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:max_width=2000,max_height=2000'],
            'plan_id' => ['required', 'integer', 'exists:planes,id'],
            'periodo' => ['required', Rule::enum(PeriodoContratado::class)],
            'admin_nombre' => ['required', 'string', 'max:150'],
            'admin_email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
        ];
    }

    /**
     * El correo no puede tener una invitación `pendiente` vigente en ninguna municipalidad.
     * Se comprueba aquí y no en `rules()` para dar su propio mensaje: `unique:users` y esta
     * comparten la clave de mensaje `unique`. La vigencia usa la hora de la BD (Principio II).
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validador): void {
                if ($validador->errors()->has('admin_email')) {
                    return;
                }

                $sinPendiente = validator(
                    ['admin_email' => $this->input('admin_email')],
                    ['admin_email' => [
                        Rule::unique('invitaciones', 'email')->where(
                            fn ($consulta) => $consulta
                                ->where('estado', 'pendiente')
                                ->where('vence_en', '>', app(RelojDeBaseDeDatos::class)->expresionAhora()),
                        ),
                    ]],
                );

                if ($sinPendiente->fails()) {
                    $validador->errors()->add('admin_email', 'El correo ya tiene una invitación pendiente.');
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
            'razon_social' => 'razón social',
            'ruc' => 'RUC',
            'ubigeo' => 'ubigeo',
            'tipo' => 'tipo de municipalidad',
            'slug' => 'identificador corto',
            'logo' => 'logo',
            'plan_id' => 'plan',
            'periodo' => 'periodo contratado',
            'admin_nombre' => 'nombre del administrador',
            'admin_email' => 'correo del administrador',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ruc.unique' => 'Ya existe una municipalidad con ese RUC.',
            'slug.unique' => 'Ese identificador corto ya está en uso.',
            'admin_email.unique' => 'Ya existe una cuenta con ese correo.',
            'logo.image' => 'El logo debe ser una imagen PNG, JPG o WebP.',
            'logo.mimes' => 'El logo debe ser PNG, JPG o WebP (no se admite SVG).',
            'logo.max' => 'El logo no puede pesar más de 1 MB.',
            'logo.dimensions' => 'El logo no puede superar 2000 × 2000 píxeles.',
            'plan_id.exists' => 'El plan elegido no existe.',
            'periodo.enum' => 'El periodo debe ser mensual, trimestral o anual.',
        ];
    }
}
