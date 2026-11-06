<?php

namespace Database\Seeders;

use App\Enums\Rol;
use App\Models\Postulante;
use App\Models\User;
use App\Services\MunicipalidadActual;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class DatabaseSeeder extends Seeder
{
    public const CORREO_POSTULANTE_DE_PRUEBA = 'postulante@municas.test';

    /** DNI ficticio reservado para datos de prueba; no corresponde a una persona real. */
    public const DNI_DE_PRUEBA = '00000001';

    /**
     * Los planes se cargan en todo entorno. Los usuarios de prueba solo en `local` y solo si
     * `MUNICAS_CONTRASENA_DE_PRUEBA` está definida y cumple la política de contraseñas.
     */
    public function run(MunicipalidadActual $municipalidadActual, RelojDeBaseDeDatos $reloj): void
    {
        $this->call(PlanSeeder::class);

        if (! app()->environment('local')) {
            return;
        }

        $contrasena = config('municas.contrasena_de_prueba');

        if (! is_string($contrasena) || Validator::make(['clave' => $contrasena], ['clave' => ['required', Password::defaults()]])->fails()) {
            $this->command?->warn('Sin usuarios de prueba: define MUNICAS_CONTRASENA_DE_PRUEBA en .env con una contraseña válida (mínimo 12 caracteres).');

            return;
        }

        // User usa BelongsToTenant: el postulante es una cuenta global y se crea en contexto global.
        $municipalidadActual->sinAislamiento(fn () => $this->crearPostulanteDePrueba($contrasena, $reloj));
    }

    /**
     * Crea (o actualiza, si ya existe) la cuenta completa de un postulante: User con rol
     * postulante y correo verificado, más su Postulante con la política de privacidad aceptada.
     */
    private function crearPostulanteDePrueba(string $contrasena, RelojDeBaseDeDatos $reloj): void
    {
        $ahora = $reloj->ahora();

        $cuenta = User::query()->firstOrNew(['email' => self::CORREO_POSTULANTE_DE_PRUEBA]);
        $cuenta->forceFill([
            'name' => 'Postulante de Prueba',
            'password' => $contrasena,
            'rol' => Rol::Postulante,
            'tenant_id' => null,
            'email_verified_at' => $cuenta->email_verified_at ?? $ahora,
        ])->save();

        $postulante = Postulante::query()->firstOrNew(['user_id' => $cuenta->id]);
        $postulante->forceFill([
            'dni' => self::DNI_DE_PRUEBA,
            'nombres' => 'Postulante de Prueba',
            'fecha_nacimiento' => '1995-06-15',
            'celular' => '900000001',
            'politica_aceptada_en' => $postulante->politica_aceptada_en ?? $ahora,
            'politica_version' => config('municas.politica_privacidad_version'),
        ])->save();
    }
}
