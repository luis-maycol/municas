<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Enums\Rol;
use App\Models\Postulante;
use App\Models\User;
use App\Rules\Dni;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    private const EDAD_MINIMA = 18;

    private const EDAD_MAXIMA = 100;

    public function __construct(private readonly RelojDeBaseDeDatos $reloj) {}

    /**
     * Registra a un ciudadano: crea su cuenta global de postulante y sus datos de identidad.
     *
     * El registro público solo crea cuentas de postulante (FR-011): no recibe ni asigna roles
     * ni municipalidad. Corre dentro del contexto global acotado de `contexto.acotado` en
     * `register.store` (R-03), así que aquí no se declara ningún contexto.
     *
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): User
    {
        $datos = Validator::make($this->normalizar($input), $this->reglas(), $this->mensajes())->validate();
        $ahora = $this->reloj->ahora();

        return DB::transaction(function () use ($datos, $ahora): User {
            $cuenta = new User([
                'name' => $datos['nombres'],
                'email' => $datos['email'],
                'password' => $datos['password'],
            ]);
            $cuenta->setAttribute('rol', Rol::Postulante);
            $cuenta->save();

            $postulante = new Postulante(['celular' => $datos['celular']]);
            $postulante->forceFill([
                'dni' => $datos['dni'],
                'nombres' => $datos['nombres'],
                'fecha_nacimiento' => $datos['fecha_nacimiento'],
                'politica_aceptada_en' => $ahora,
                'politica_version' => config('municas.politica_privacidad_version'),
            ]);
            $cuenta->postulante()->save($postulante);

            return $cuenta;
        });
    }

    /**
     * Correo en minúsculas y sin espacios; nombres sin espacios sobrantes (FR-010).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function normalizar(array $input): array
    {
        if (is_string($input['email'] ?? null)) {
            $input['email'] = Str::lower((string) preg_replace('/\s+/u', '', $input['email']));
        }

        if (is_string($input['nombres'] ?? null)) {
            $input['nombres'] = Str::squish($input['nombres']);
        }

        return $input;
    }

    /**
     * La edad se mide con la fecha de hoy en Lima, tomada del reloj de la BD (Principio II).
     *
     * @return array<string, mixed>
     */
    private function reglas(): array
    {
        $hoy = $this->reloj->ahora()->setTimezone('America/Lima')->startOfDay();

        return [
            'dni' => ['required', 'string', new Dni, Rule::unique('postulantes', 'dni')],
            'nombres' => ['required', 'string', 'max:150'],
            'fecha_nacimiento' => [
                'required',
                'date_format:Y-m-d',
                'before_or_equal:'.$hoy->subYears(self::EDAD_MINIMA)->toDateString(),
                'after:'.$hoy->subYears(self::EDAD_MAXIMA + 1)->toDateString(),
            ],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'celular' => ['required', 'string', 'regex:/^9\d{8}$/D'],
            'password' => $this->passwordRules(),
            'acepta_politica' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function mensajes(): array
    {
        return [
            'dni.required' => 'Ingresa tu DNI.',
            'dni.unique' => 'Ya existe una cuenta con este DNI. Si es tuyo, inicia sesión o recupera tu contraseña.',
            'nombres.required' => 'Ingresa tus nombres y apellidos.',
            'nombres.max' => 'Los nombres y apellidos no pueden superar los 150 caracteres.',
            'fecha_nacimiento.required' => 'Ingresa tu fecha de nacimiento.',
            'fecha_nacimiento.date_format' => 'La fecha de nacimiento no es válida.',
            'fecha_nacimiento.before_or_equal' => 'Debes tener al menos '.self::EDAD_MINIMA.' años para registrarte.',
            'fecha_nacimiento.after' => 'La fecha de nacimiento indica más de '.self::EDAD_MAXIMA.' años; revisa el año.',
            'email.required' => 'Ingresa tu correo electrónico.',
            'email.email' => 'El correo electrónico no es válido.',
            'email.unique' => 'Ya existe una cuenta con este correo electrónico.',
            'celular.required' => 'Ingresa tu número de celular.',
            'celular.regex' => 'El celular debe tener 9 dígitos y empezar con 9.',
            'acepta_politica.accepted' => 'Debes aceptar la política de privacidad para crear tu cuenta.',
        ];
    }
}
