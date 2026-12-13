<?php

namespace App\Providers;

use App\Auth\ProveedorDeUsuarios;
use App\Contracts\ConvocatoriasPublicadasDeLaMunicipalidad;
use App\Contracts\FirmadorDocumental;
use App\Contracts\PostulacionesAbiertasDelPostulante;
use App\Contracts\PostulacionesDelPeriodo;
use App\Models\Passkey;
use App\Policies\PostulantePolicy;
use App\Services\ConvocatoriasPublicadasEnLaBd;
use App\Services\MunicipalidadActual;
use App\Services\PostulacionesDelPostulante;
use App\Services\SelloIntegridadFirmador;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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
        $this->app->bind(ConvocatoriasPublicadasDeLaMunicipalidad::class, ConvocatoriasPublicadasEnLaBd::class);
        $this->app->bind(PostulacionesAbiertasDelPostulante::class, PostulacionesDelPostulante::class);
        $this->app->bind(PostulacionesDelPeriodo::class, PostulacionesDelPostulante::class);
        $this->app->bind(FirmadorDocumental::class, SelloIntegridadFirmador::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthentication();
        $this->configureGates();
        $this->configureRateLimiting();
        $this->configureTrustedProxies();
        $this->configureDevCommands();
    }

    /**
     * `composer run dev` escucha también las colas de verificación y de constancias (R-94); sin
     * esto, sus trabajos se quedarían en espera en desarrollo.
     */
    protected function configureDevCommands(): void
    {
        $colas = implode(',', [(string) config('municas.cola_verificacion'), (string) config('municas.cola_constancias'), 'default']);

        DevCommands::artisan("queue:listen --tries=1 --timeout=0 --queue={$colas}", 'queue');
    }

    /**
     * Solo los rangos publicados por Cloudflare pueden informar la IP real del visitante
     * (FR-007, R-48). Fuera de ellos, X-Forwarded-For y X-Forwarded-Proto se ignoran.
     */
    protected function configureTrustedProxies(): void
    {
        /** @var list<string> $rangos */
        $rangos = config('municas.rangos_cloudflare');

        TrustProxies::at($rangos);
    }

    /**
     * Límite del formulario público de demo (FR-018, R-26): 3 envíos por hora por IP y 3 por
     * hora por correo normalizado. Cuenta todos los envíos, también los que descarta el
     * anti-spam, porque el middleware `throttle:demo` actúa antes del controlador.
     *
     * Límite de los resultados públicos (R-107): por cuenta o, sin sesión, por IP. Lee la
     * configuración en cada petición, y no en el archivo de rutas, porque `route:cache` dejaría
     * el valor fijo hasta el siguiente despliegue.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('demo', function (Request $request): array {
            $correo = mb_strtolower(trim($request->string('correo')->value()));

            return [
                Limit::perHour(3)->by('ip:'.$request->ip())->response($this->respuestaDeDemoLimitada(...)),
                Limit::perHour(3)->by('correo:'.$correo)->response($this->respuestaDeDemoLimitada(...)),
            ];
        });

        RateLimiter::for('resultados', fn (Request $request): Limit => Limit::perMinute(config()->integer('municas.limite_resultados_por_minuto'))
            ->by($request->user() === null ? 'ip:'.$request->ip() : 'cuenta:'.$request->user()->getAuthIdentifier()));
    }

    /**
     * 429 en español con los minutos que faltan para volver a enviar.
     *
     * @param  array<string, string|int>  $cabeceras
     */
    private function respuestaDeDemoLimitada(Request $request, array $cabeceras): JsonResponse
    {
        $minutos = max(1, (int) ceil(((int) ($cabeceras['Retry-After'] ?? 60)) / 60));
        $espera = $minutos === 1 ? '1 minuto' : "{$minutos} minutos";

        return response()->json(
            ['message' => "Se alcanzó el límite de solicitudes por hora. Espera {$espera} para enviar otra."],
            429,
            $cabeceras,
            JSON_UNESCAPED_UNICODE,
        );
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
