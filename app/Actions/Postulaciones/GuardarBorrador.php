<?php

namespace App\Actions\Postulaciones;

use App\Enums\EstadoConvocatoria;
use App\Enums\TipoBonificacion;
use App\Models\Convocatoria;
use App\Models\Postulacion;
use App\Models\Puesto;
use App\Models\Requisito;
use App\Models\Sustento;
use App\Services\AceptacionDeclarada;
use App\Services\CompletitudDelEnvio;
use App\Services\RelojDeBaseDeDatos;
use App\Services\ResultadoDelEnvio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Cambios del borrador de la postulación (FR-008, FR-009, FR-011, R-84, R-85). Cada guardado es
 * un `UPDATE` condicional que sube `revision` solo si la convocatoria sigue en plazo según la hora
 * de la BD (en la misma sentencia) y, si se indica, si el borrador sigue en la revisión que vio
 * el postulante. Corre en una transacción `READ COMMITTED` (`enLecturaConfirmada`): no deja
 * candados sobre la convocatoria.
 */
class GuardarBorrador
{
    /** Pide recargar cuando lo marcado ya no es una declaración vigente de la convocatoria. */
    public const string DECLARACION_NO_VIGENTE = 'Esta declaración ya no está vigente o no es de esta convocatoria. Recarga la página y vuelve a leerla.';

    public const string BONIFICACION_INACTIVA = 'Esta convocatoria no otorga esa bonificación.';

    public function __construct(
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly CompletitudDelEnvio $completitud,
    ) {}

    /**
     * Respuesta a un requisito del puesto: la declaración y las entradas del perfil elegidas
     * (FR-011 a FR-013). Las entradas ya se validaron como del postulante.
     *
     * @param  list<int>  $formaciones
     * @param  list<int>  $experiencias
     *
     * @throws ValidationException en `revision` o en `plazo`
     */
    public function respuesta(Postulacion $postulacion, Requisito $requisito, int $revision, string $declaracion, array $formaciones, array $experiencias): Postulacion
    {
        return ConfirmarPostulacion::enLecturaConfirmada(function () use ($postulacion, $requisito, $revision, $declaracion, $formaciones, $experiencias): Postulacion {
            $borrador = $this->releer($postulacion)->borrador;
            $borrador['respuestas'][(string) $requisito->id] = [
                'declaracion' => $declaracion,
                'formaciones' => array_values(array_unique($formaciones)),
                'experiencias' => array_values(array_unique($experiencias)),
            ];

            $this->subirRevision($postulacion, $revision, ['borrador' => $borrador]);

            return $this->releer($postulacion);
        });
    }

    /**
     * Bonificaciones de ley marcadas (FR-018): solo las activas en la convocatoria. Desmarcar una
     * desvincula sus sustentos en la misma transacción que sube la revisión (R-87); la versión
     * vigente no se toca.
     *
     * @param  list<TipoBonificacion>  $marcadas
     *
     * @throws ValidationException en `bonificaciones.N`, `revision` o `plazo`
     */
    public function bonificaciones(Postulacion $postulacion, int $revision, array $marcadas): Postulacion
    {
        $activas = TipoBonificacion::activasEn(Convocatoria::query()->useWritePdo()->findOrFail($postulacion->convocatoria_id));
        $inactivas = [];

        foreach ($marcadas as $indice => $marcada) {
            if (! in_array($marcada, $activas, true)) {
                $inactivas["bonificaciones.{$indice}"] = self::BONIFICACION_INACTIVA;
            }
        }

        if ($inactivas !== []) {
            throw ValidationException::withMessages($inactivas);
        }

        $valores = array_values(array_map(
            fn (TipoBonificacion $tipo): string => $tipo->value,
            array_filter($activas, fn (TipoBonificacion $tipo): bool => in_array($tipo, $marcadas, true)),
        ));

        return ConfirmarPostulacion::enLecturaConfirmada(function () use ($postulacion, $revision, $valores): Postulacion {
            $borrador = $this->releer($postulacion)->borrador;
            $borrador['bonificaciones'] = $valores;

            $this->subirRevision($postulacion, $revision, ['borrador' => $borrador]);

            Sustento::query()
                ->where('postulacion_id', $postulacion->id)
                ->whereNotNull('bonificacion')
                ->whereNotIn('bonificacion', $valores)
                ->whereNull('desvinculado_en')
                ->update(['desvinculado_en' => $this->reloj->expresionAhora()]);

            return $this->releer($postulacion);
        });
    }

    /**
     * Cambio de puesto como corrección (FR-008a): quita del borrador las respuestas del puesto
     * anterior y desvincula sus sustentos de requisito, en la misma transacción que sube la
     * revisión. Se conservan lo que no depende del puesto (declaraciones, bonificaciones y sus
     * sustentos) y las entradas del perfil. Elegir el puesto que ya tiene no cambia nada. La
     * versión vigente no se toca: sigue con su puesto y sus sustentos hasta el próximo envío.
     *
     * @throws ValidationException en `revision` o en `plazo`
     */
    public function puesto(Postulacion $postulacion, Puesto $puesto, int $revision): Postulacion
    {
        return ConfirmarPostulacion::enLecturaConfirmada(function () use ($postulacion, $puesto, $revision): Postulacion {
            $actual = $this->releer($postulacion);

            if ($actual->puesto_id === $puesto->id) {
                return $actual;
            }

            $borrador = $actual->borrador;
            $borrador['respuestas'] = [];

            $this->subirRevision($postulacion, $revision, ['borrador' => $borrador, 'puesto_id' => $puesto->id]);

            Sustento::query()
                ->where('postulacion_id', $postulacion->id)
                ->whereNotNull('requisito_id')
                ->whereNull('desvinculado_en')
                ->update(['desvinculado_en' => $this->reloj->expresionAhora()]);

            return $this->releer($postulacion);
        });
    }

    /**
     * Declaraciones juradas, formatos y consentimiento marcados en el paso «Declaraciones» (FR-019,
     * FR-020, R-89). Solo marca el borrador, sin hora: la aceptación se registra al enviar. Cada
     * una debe ser una declaración vigente de la convocatoria (por tipo y referencia); la huella
     * se guarda tal como la mostró el navegador y el envío la vuelve a comparar.
     *
     * @param  list<AceptacionDeclarada>  $marcadas
     *
     * @throws ValidationException en `declaraciones.N`, `revision` o `plazo`
     */
    public function declaraciones(Postulacion $postulacion, int $revision, array $marcadas): Postulacion
    {
        $requeridas = $this->completitud->declaracionesRequeridas($postulacion);
        $ajenas = [];

        foreach ($marcadas as $indice => $marcada) {
            if ($this->completitud->buscar($requeridas, $marcada) === null) {
                $ajenas["declaraciones.{$indice}"] = self::DECLARACION_NO_VIGENTE;
            }
        }

        if ($ajenas !== []) {
            throw ValidationException::withMessages($ajenas);
        }

        return ConfirmarPostulacion::enLecturaConfirmada(function () use ($postulacion, $revision, $marcadas): Postulacion {
            $borrador = $this->releer($postulacion)->borrador;
            $borrador['declaraciones'] = array_map(fn (AceptacionDeclarada $marcada): array => $marcada->enBorrador(), $marcadas);

            $this->subirRevision($postulacion, $revision, ['borrador' => $borrador]);

            return $this->releer($postulacion);
        });
    }

    /**
     * Sube `revision` (y guarda `$cambios`) con la guarda de plazo de R-84 en la propia sentencia:
     * cierre posterior a la hora de la BD y convocatoria no final. Con `$esperada`, solo si el
     * borrador sigue en esa revisión. Devuelve la revisión nueva. Lo usan también la subida y el
     * retiro de sustentos, que bloquean así la fila de la postulación (R-85, R-87).
     *
     * @param  array<string, mixed>  $cambios
     *
     * @throws ValidationException en `revision` o en `plazo`
     */
    public function subirRevision(Postulacion $postulacion, ?int $esperada, array $cambios = []): int
    {
        $consulta = Postulacion::query()
            ->whereKey($postulacion->id)
            ->whereHas('convocatoria', fn (Builder $convocatoria): Builder => $convocatoria
                ->where('postulacion_cierre_en', '>', $this->reloj->expresionAhora())
                ->whereNotIn('estado', array_filter(EstadoConvocatoria::cases(), fn (EstadoConvocatoria $estado): bool => $estado->esFinal())));

        if ($esperada !== null) {
            $consulta->where('revision', $esperada);
        }

        $valores = array_map(
            fn (mixed $valor): mixed => is_array($valor) ? json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) : $valor,
            $cambios,
        );

        if ($consulta->increment('revision', 1, $valores) === 0) {
            throw ValidationException::withMessages($this->motivo($postulacion, $esperada));
        }

        return $this->releer($postulacion)->revision;
    }

    private function releer(Postulacion $postulacion): Postulacion
    {
        return Postulacion::query()->useWritePdo()->findOrFail($postulacion->id);
    }

    /**
     * Por qué no se guardó: el borrador cambió en otra ventana, o la convocatoria ya no recibe
     * cambios (cerrada, cancelada o finalizada).
     *
     * @return array<string, string>
     */
    private function motivo(Postulacion $postulacion, ?int $esperada): array
    {
        $actual = $this->releer($postulacion);

        if ($esperada !== null && $actual->revision !== $esperada) {
            return ['revision' => 'Tu postulación cambió en otra ventana. Recarga la página para ver lo último.'];
        }

        $convocatoria = Convocatoria::query()->useWritePdo()->findOrFail($actual->convocatoria_id);

        return ['plazo' => match (true) {
            $convocatoria->estado === EstadoConvocatoria::Cancelada => 'La convocatoria fue cancelada y ya no recibe postulaciones.',
            $convocatoria->estado->esFinal() || $convocatoria->postulacion_cierre_en === null => 'La convocatoria ya no recibe postulaciones.',
            default => ResultadoDelEnvio::fueraDePlazo($convocatoria->postulacion_cierre_en)->mensaje,
        }];
    }
}
