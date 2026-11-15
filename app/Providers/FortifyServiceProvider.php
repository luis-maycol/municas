<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Auth\ProveedorDeUsuarios;
use App\Http\Responses\InicioSegunRolResponse;
use App\Http\Responses\RestablecimientoNeutroResponse;
use App\Models\Municipalidad;
use App\Models\User;
use App\Services\BloqueoDeAcceso;
use Closure;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
        Fortify::authenticateUsing($this->autenticar(...));
    }

    /**
     * Mismas credenciales que el inicio de sesión por defecto, pero el personal de una
     * municipalidad de baja no entra (FR-004c). Devolver `null` deja a Fortify responder con su
     * mensaje genérico de credenciales inválidas, sin revelar el motivo.
     */
    private function autenticar(Request $request): ?User
    {
        $proveedor = Auth::guard('web')->getProvider();

        if (! $proveedor instanceof ProveedorDeUsuarios) {
            return null;
        }

        $usuario = $proveedor->retrieveByCredentials([Fortify::username() => $request->string(Fortify::username())->toString()]);
        $credenciales = ['password' => $request->string('password')->toString()];

        if (! $usuario instanceof User || ! $proveedor->validateCredentials($usuario, $credenciales)) {
            return null;
        }

        if ($usuario->esPersonal() && $this->municipalidadDeBaja($usuario)) {
            return null;
        }

        $proveedor->rehashPasswordIfRequired($usuario, $credenciales);

        return $usuario;
    }

    private function municipalidadDeBaja(User $usuario): bool
    {
        return Municipalidad::query()->useWritePdo()->whereKey($usuario->tenant_id)->first(['id', 'estado'])?->estaDeBaja() ?? false;
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
            'registroAbierto' => (bool) config('municas.registro_postulantes_abierto'),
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

        // Cerrado, la página solo avisa que abrirá pronto; abierto en producción (demo), pide usar
        // solo datos ficticios hasta el acuerdo de tratamiento de datos (FR-038a, FR-038b, R-55).
        Fortify::registerView(fn () => config('municas.registro_postulantes_abierto')
            ? Inertia::render('auth/register', [
                'passwordRules' => Password::defaults()->toPasswordRulesString(),
                'politicaVersion' => config('municas.politica_privacidad_version'),
                'avisoDatosFicticios' => app()->isProduction(),
            ])
            : Inertia::render('auth/registro-cerrado'));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        // 5 por minuto por clave y bloqueo de 15 minutos tras 10 fallos seguidos (FR-014c, R-15).
        RateLimiter::for('login', fn (Request $request): Limit|Response => $this->limiteDeAcceso(
            $request,
            BloqueoDeAcceso::LOGIN,
            BloqueoDeAcceso::claveDeLogin($request),
            'Demasiados intentos de inicio de sesión.',
            ['email'],
        ));

        RateLimiter::for('two-factor', fn (Request $request): Limit|Response => $this->limiteDeAcceso(
            $request,
            BloqueoDeAcceso::DESAFIO,
            BloqueoDeAcceso::claveDeDesafio($request),
            'Demasiados intentos con el código de verificación.',
            ['code', 'recovery_code'],
        ));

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
                    fn (int $segundos): string => 'Se alcanzó el máximo de 6 enlaces de verificación por hora. Se podrá pedir otro en '.$this->minutos($segundos).'.',
                ),
            );
        });

        // Fortify no ofrece limitador configurable para POST /register: se añade a su ruta, junto al
        // interruptor del registro de postulantes, que corta antes de validar (FR-038a, R-55).
        $this->app->booted(function (): void {
            $rutas = Route::getRoutes();
            $rutas->refreshNameLookups();
            $rutas->getByName('register.store')?->middleware(['throttle:registro', 'registro.abierto']);
        });
    }

    /**
     * Con la clave bloqueada responde 429 sin llegar al controlador; si no, aplica el límite de
     * 5 por minuto. La clave del límite es la misma que usa Fortify (`correo|IP` o `login.id|IP`).
     *
     * @param  BloqueoDeAcceso::LOGIN|BloqueoDeAcceso::DESAFIO  $tipo
     * @param  list<string>  $campos
     */
    private function limiteDeAcceso(Request $request, string $tipo, string $clave, string $motivo, array $campos): Limit|Response
    {
        $segundosDeBloqueo = app(BloqueoDeAcceso::class)->segundosRestantes($tipo, $clave);

        if ($segundosDeBloqueo > 0) {
            return $this->accesoRechazado(
                $request,
                $segundosDeBloqueo,
                'El acceso quedó bloqueado por seguridad tras 10 intentos fallidos seguidos. Se podrá intentar de nuevo en '.$this->minutos($segundosDeBloqueo).'.',
                $campos,
            );
        }

        return Limit::perMinute(5)->by($clave)->response(
            fn (Request $request, array $headers): Response => $this->accesoRechazado(
                $request,
                $segundos = (int) ($headers['Retry-After'] ?? 60),
                "{$motivo} Se podrá intentar de nuevo en {$segundos} segundos.",
                $campos,
            ),
        );
    }

    /**
     * 429 con el tiempo de espera. El formulario de Inertia vuelve a la página con el aviso en
     * sus campos (anunciado por `InputError`), porque Inertia no muestra el cuerpo de un 429.
     *
     * @param  list<string>  $campos
     */
    private function accesoRechazado(Request $request, int $segundos, string $texto, array $campos): Response
    {
        $headers = ['Retry-After' => $segundos];

        if ($request->expectsJson()) {
            return new JsonResponse(['message' => $texto], 429, $headers);
        }

        if ($request->header('X-Inertia')) {
            return back()->withErrors(array_fill_keys($campos, $texto));
        }

        return response($texto, 429, $headers);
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
