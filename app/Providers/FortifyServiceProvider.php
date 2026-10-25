<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Http\Responses\InicioSegunRolResponse;
use App\Http\Responses\RestablecimientoNeutroResponse;
use Closure;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\RegisterResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Contracts\VerifyEmailResponse;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Responses\LoginResponse as FortifyLoginResponse;
use Laravel\Fortify\Http\Responses\RegisterResponse as FortifyRegisterResponse;
use Laravel\Fortify\Http\Responses\TwoFactorLoginResponse as FortifyTwoFactorLoginResponse;
use Laravel\Fortify\Http\Responses\VerifyEmailResponse as FortifyVerifyEmailResponse;
use Symfony\Component\HttpFoundation\Response;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SuccessfulPasswordResetLinkRequestResponse::class, RestablecimientoNeutroResponse::class);
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, RestablecimientoNeutroResponse::class);

        $this->app->bind(LoginResponse::class, fn () => new InicioSegunRolResponse(new FortifyLoginResponse));
        $this->app->bind(TwoFactorLoginResponse::class, fn () => new InicioSegunRolResponse(new FortifyTwoFactorLoginResponse));
        $this->app->bind(RegisterResponse::class, fn () => new InicioSegunRolResponse(new FortifyRegisterResponse));
        $this->app->bind(VerifyEmailResponse::class, fn () => new InicioSegunRolResponse(
            new FortifyVerifyEmailResponse,
            'Verificamos tu correo. Ya puedes postular a las convocatorias.',
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'politicaVersion' => config('municas.politica_privacidad_version'),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });

        // Antes de validar: superado el límite no se informa si el DNI o el correo existen (FR-010e, R-17).
        RateLimiter::for('registro', function (Request $request) {
            $correo = is_string($request->input('email')) ? $request->input('email') : '';
            $clave = Str::lower((string) preg_replace('/\s+/u', '', $correo)).'|'.$request->ip();

            return Limit::perMinute(5)->by($clave)->response(
                fn (Request $request, array $headers): Response => $this->demasiadosIntentos(
                    $request,
                    $headers,
                    fn (int $segundos): string => "Demasiados intentos de registro. Espera {$segundos} segundos e inténtalo de nuevo.",
                ),
            );
        });

        // Envío y uso del enlace con contadores separados: los reenvíos no bloquean la verificación (FR-012a).
        RateLimiter::for('verificacion', function (Request $request) {
            return Limit::perHour(6)->by($request->route()?->getName().'|'.$request->user()?->getAuthIdentifier())->response(
                fn (Request $request, array $headers): Response => $this->demasiadosIntentos(
                    $request,
                    $headers,
                    fn (int $segundos): string => 'Ya pediste 6 enlaces de verificación en la última hora. Espera '.$this->minutos($segundos).' para pedir otro.',
                ),
            );
        });

        // Fortify no ofrece limitador configurable para POST /register: se añade a su ruta.
        $this->app->booted(function (): void {
            $rutas = Route::getRoutes();
            $rutas->refreshNameLookups();
            $rutas->getByName('register.store')?->middleware('throttle:registro');
        });
    }

    /**
     * 429 con el tiempo de espera: JSON para las peticiones que lo piden y aviso (toast) en
     * la misma página para los formularios de Inertia.
     *
     * @param  array<string, int|string>  $headers
     * @param  Closure(int): string  $mensaje
     */
    private function demasiadosIntentos(Request $request, array $headers, Closure $mensaje): Response
    {
        $texto = $mensaje((int) ($headers['Retry-After'] ?? 60));

        if ($request->expectsJson()) {
            return new JsonResponse(['message' => $texto], 429, $headers);
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => $texto]);

        return back();
    }

    private function minutos(int $segundos): string
    {
        $minutos = max(1, (int) ceil($segundos / 60));

        return $minutos === 1 ? '1 minuto' : "{$minutos} minutos";
    }
}
