<?php

namespace App\Providers;

use App\Auth\ProveedorDeUsuarios;
use App\Contracts\ConvocatoriasPublicadasDeLaMunicipalidad;
use App\Contracts\PostulacionesAbiertasDelPostulante;
use App\Models\Passkey;
use App\Policies\PostulantePolicy;
use App\Services\MunicipalidadActual;
use App\Services\SinConvocatoriasPublicadas;
use App\Services\SinPostulaciones;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Pluralizer;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Passkeys\Passkeys;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(MunicipalidadActual::class);
        $this->app->bind(ConvocatoriasPublicadasDeLaMunicipalidad::class, SinConvocatoriasPublicadas::class);
        $this->app->bind(PostulacionesAbiertasDelPostulante::class, SinPostulaciones::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthentication();
        $this->configureGates();
    }

    /**
     * Habilidades que no dependen de un modelo concreto.
     */
    protected function configureGates(): void
    {
        Gate::define('postular', [PostulantePolicy::class, 'postular']);
    }

    /**
     * Proveedor de usuarios que consulta `users` en un contexto global declarado (R-03).
     */
    protected function configureAuthentication(): void
    {
        Auth::provider('municas', fn (Application $app, array $config): ProveedorDeUsuarios => new ProveedorDeUsuarios(
            $app->make('hash'),
            $config['model'],
        ));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Schema::defaultStringLength(191);

        Pluralizer::useLanguage('spanish');

        Passkeys::usePasskeyModel(Passkey::class);

        Model::shouldBeStrict(! app()->isProduction());

        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): Password => app()->isProduction()
            ? Password::min(12)->uncompromised()
            : Password::min(12),
        );
    }
}
