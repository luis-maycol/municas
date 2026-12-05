<?php

namespace App\Http\Controllers\Postulante;

use App\Actions\Postulantes\ConfirmarCambioCorreo;
use App\Actions\Postulantes\SolicitarCambioCorreo;
use App\Actions\Postulantes\SolicitarCorreccionIdentidad;
use App\Actions\Postulantes\SolicitarEliminacionCuenta;
use App\Contracts\PostulacionesAbiertasDelPostulante;
use App\Enums\EstadoSolicitud;
use App\Http\Controllers\Controller;
use App\Http\Requests\Postulante\ActualizarPerfilRequest;
use App\Http\Requests\Postulante\SolicitarCambioCorreoRequest;
use App\Http\Requests\Postulante\SolicitarCorreccionRequest;
use App\Http\Requests\Postulante\SolicitarEliminacionRequest;
use App\Models\CambioCorreo;
use App\Models\ExperienciaLaboral;
use App\Models\FormacionAcademica;
use App\Models\Postulante;
use App\Models\SolicitudCorreccionIdentidad;
use App\Models\User;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Perfil del postulante (FR-010a, FR-010b, FR-013, FR-019). Siempre el de la cuenta en
 * sesión: no hay IDs en la ruta. Corre en el contexto global acotado de `/postulante`.
 */
class PerfilController extends Controller
{
    public function show(Request $request, RelojDeBaseDeDatos $reloj): Response
    {
        $postulante = self::postulanteDe($request);
        Gate::authorize('view', $postulante);

        $cuenta = $postulante->user;
        $cambioPendiente = CambioCorreo::query()
            ->where('user_id', $cuenta->id)
            ->whereNull('confirmado_en')
            ->where('vence_en', '>', $reloj->expresionAhora())
            ->latest('id')
            ->first();

        return Inertia::render('postulante/perfil/index', [
            'identidad' => [
                'dni' => $postulante->dni,
                'nombres' => $postulante->nombres,
                'fecha_nacimiento' => $postulante->fecha_nacimiento->toDateString(),
            ],
            'contacto' => [
                'email' => $cuenta->email,
                'email_verificado' => $cuenta->email_verified_at !== null,
                'email_pendiente' => $cambioPendiente?->email_nuevo,
                'celular' => $postulante->celular,
            ],
            'formaciones' => $postulante->formaciones()->orderByDesc('fecha_obtencion')->get()
                ->map(fn (FormacionAcademica $formacion): array => [
                    'id' => $formacion->id,
                    'nivel' => $formacion->nivel->value,
                    'nivel_etiqueta' => $formacion->nivel->etiqueta(),
                    'institucion' => $formacion->institucion,
                    'carrera' => $formacion->carrera,
                    'fecha_obtencion' => $formacion->fecha_obtencion->toDateString(),
                ]),
            'experiencias' => $postulante->experiencias()->orderByDesc('fecha_inicio')->get()
                ->map(fn (ExperienciaLaboral $experiencia): array => [
                    'id' => $experiencia->id,
                    'entidad' => $experiencia->entidad,
                    'cargo' => $experiencia->cargo,
                    'fecha_inicio' => $experiencia->fecha_inicio->toDateString(),
                    'fecha_fin' => $experiencia->fecha_fin?->toDateString(),
                    'actual' => $experiencia->actual,
                    'es_sector_publico' => $experiencia->es_sector_publico,
                ]),
            'topes' => ['formaciones' => FormacionController::TOPE, 'experiencias' => ExperienciaController::TOPE],
            'correccionesPendientes' => $postulante->solicitudesCorreccion()->where('estado', EstadoSolicitud::Pendiente)->get()
                ->map(fn (SolicitudCorreccionIdentidad $solicitud): array => [
                    'id' => $solicitud->id,
                    'campo_etiqueta' => $solicitud->etiquetaDelCampo(),
                    'valor_solicitado' => $solicitud->valor_solicitado,
                    'revision_vence_en' => $solicitud->revision_vence_en->toIso8601String(),
                ]),
            'eliminacionPendiente' => $postulante->solicitudesEliminacion()->where('estado', EstadoSolicitud::Pendiente)->exists(),
            'eliminacionBloqueada' => app(PostulacionesAbiertasDelPostulante::class)->existe($postulante)
                ? SolicitarEliminacionCuenta::MOTIVO_DE_BLOQUEO
                : null,
            // `verification-link-sent` tras «Reenviar correo de verificación» (Fortify vuelve aquí con back()).
            'estadoVerificacion' => $request->session()->get('status'),
        ]);
    }

    public function update(ActualizarPerfilRequest $request): RedirectResponse
    {
        self::postulanteDe($request)->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Guardamos tu celular.']);

        return to_route('postulante.perfil.show');
    }

    public function solicitarCambioCorreo(SolicitarCambioCorreoRequest $request, SolicitarCambioCorreo $solicitar): RedirectResponse
    {
        $email = $request->string('email')->toString();
        $solicitar->ejecutar(self::cuentaDe($request), $email);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Te enviamos un enlace a {$email}. Tu correo actual sigue vigente hasta que lo confirmes."]);

        return to_route('postulante.perfil.show');
    }

    public function confirmarCambioCorreo(Request $request, string $token, ConfirmarCambioCorreo $confirmar): RedirectResponse
    {
        try {
            $confirmar->ejecutar(self::cuentaDe($request), $token);
        } catch (ValidationException $excepcion) {
            Inertia::flash('toast', ['type' => 'error', 'message' => collect($excepcion->errors())->flatten()->first()]);

            return to_route('postulante.perfil.show');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Confirmamos tu nuevo correo.']);

        return to_route('postulante.perfil.show');
    }

    public function solicitarCorreccion(SolicitarCorreccionRequest $request, SolicitarCorreccionIdentidad $solicitar): RedirectResponse
    {
        /** @var 'dni'|'nombres'|'fecha_nacimiento' $campo */
        $campo = $request->string('campo')->toString();

        $solicitar->ejecutar(
            self::postulanteDe($request),
            $campo,
            $request->string('valor_solicitado')->toString(),
            $request->string('motivo')->toString(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Recibimos tu solicitud de corrección. La revisaremos en un plazo de 5 días hábiles.']);

        return to_route('postulante.perfil.show');
    }

    public function solicitarEliminacion(SolicitarEliminacionRequest $request, SolicitarEliminacionCuenta $solicitar): RedirectResponse
    {
        $motivo = $request->input('motivo');
        $solicitar->ejecutar(self::postulanteDe($request), is_string($motivo) ? $motivo : null);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Recibimos tu solicitud de eliminación de cuenta. Te avisaremos por correo cuando la revisemos.']);

        return to_route('postulante.perfil.show');
    }

    /**
     * El Postulante de la cuenta en sesión; una cuenta de postulante sin él no tiene perfil.
     */
    public static function postulanteDe(Request $request): Postulante
    {
        $postulante = self::cuentaDe($request)->postulante;

        abort_if($postulante === null, 404);

        return $postulante;
    }

    private static function cuentaDe(Request $request): User
    {
        $cuenta = $request->user();

        abort_unless($cuenta instanceof User, 403);

        return $cuenta;
    }
}
