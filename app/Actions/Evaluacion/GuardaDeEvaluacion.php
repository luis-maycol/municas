<?php

namespace App\Actions\Evaluacion;

use App\Enums\EstadoReclamo;
use App\Enums\EtapaDeResultados;
use App\Models\Convocatoria;
use App\Models\Postulacion;
use App\Models\ProcesoSeleccion;
use App\Models\Publicacion;
use App\Models\Reclamo;
use App\Models\User;
use App\Services\RelojDeBaseDeDatos;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Guarda de tiempo, de comité y de exclusión de cada escritura de la feature 006 (R-100, R-101).
 * El candado es la fila de `procesos_seleccion` y nunca la convocatoria (Regla 2); las ventanas
 * se deciden con la hora del Primary y el intervalo semiabierto [inicio, fin), no con la hora de
 * PHP ni del navegador. Cada acción llama a `bloquear()` dentro de su transacción y después a
 * las comprobaciones.
 */
class GuardaDeEvaluacion
{
    public const string NO_ES_DEL_COMITE = 'Solo los miembros vigentes del comité de esta convocatoria pueden hacer esto.';

    public function __construct(private readonly RelojDeBaseDeDatos $reloj) {}

    /**
     * Crea la fila de exclusión de la convocatoria si no existe y la bloquea hasta el commit.
     */
    public function bloquear(Convocatoria $convocatoria): ProcesoSeleccion
    {
        ProcesoSeleccion::unguarded(fn () => ProcesoSeleccion::query()->createOrFirst(['convocatoria_id' => $convocatoria->id]));

        return ProcesoSeleccion::query()
            ->where('convocatoria_id', $convocatoria->id)
            ->useWritePdo()
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Comprueba que la etapa esté dentro de su ventana del cronograma, según la hora de la BD.
     * La curricular exige además que la postulación ya haya cerrado; los finales corren desde
     * el inicio de la entrevista y no tienen fin propio.
     *
     * @throws ValidationException con el motivo en `plazo`
     */
    public function comprobarVentana(Convocatoria $convocatoria, EtapaDeResultados $etapa): void
    {
        $motivo = $this->motivoDeVentanaCerrada($convocatoria, $etapa);

        if ($motivo !== null) {
            throw ValidationException::withMessages(['plazo' => $motivo]);
        }
    }

    /**
     * Por qué la etapa no admite escrituras ahora, o `null` si su ventana está abierta. Es lo que
     * `comprobarVentana()` lanza como error y lo que las pantallas muestran como aviso.
     */
    public function motivoDeVentanaCerrada(Convocatoria $convocatoria, EtapaDeResultados $etapa): ?string
    {
        $cronograma = Convocatoria::query()->whereKey($convocatoria->id)->useWritePdo()->firstOrFail();
        $ahora = $this->reloj->ahora();

        return match ($etapa) {
            EtapaDeResultados::Curricular => $this->motivoCurricular($cronograma, $ahora),
            EtapaDeResultados::Entrevista => $this->motivoDeVentana('La entrevista', $cronograma->entrevista_inicio_en, $cronograma->entrevista_fin_en, $ahora),
            EtapaDeResultados::Finales => $this->motivoDeVentana('La entrevista', $cronograma->entrevista_inicio_en, null, $ahora),
        };
    }

    /**
     * Comprueba lo que la entrevista exige de la etapa anterior, aunque su ventana esté abierta.
     *
     * @throws ValidationException con el motivo en `bloqueo`
     */
    public function comprobarBloqueoDeEntrevista(Convocatoria $convocatoria): void
    {
        $motivo = $this->motivoDeEntrevistaBloqueada($convocatoria);

        if ($motivo !== null) {
            throw ValidationException::withMessages(['bloqueo' => $motivo]);
        }
    }

    /**
     * Por qué la entrevista no se puede registrar aunque su ventana esté abierta (FR-033): los
     * resultados curriculares tienen que estar publicados, su plazo de reclamos vencido y no
     * puede quedar un reclamo sin resolver. `null` si nada lo impide.
     */
    public function motivoDeEntrevistaBloqueada(Convocatoria $convocatoria): ?string
    {
        $publicacion = Publicacion::query()
            ->where('convocatoria_id', $convocatoria->id)
            ->where('etapa', EtapaDeResultados::Curricular)
            ->orderByDesc('numero')
            ->useWritePdo()
            ->first();

        if ($publicacion === null) {
            return 'Primero se publican los resultados de la evaluación curricular.';
        }

        $fin = $publicacion->reclamos_fin_en;

        if ($fin !== null && $this->reloj->ahora() < $fin) {
            $ultimo = $fin->setTimezone('America/Lima')->subMinute();

            return "El plazo de reclamos de la evaluación curricular sigue abierto hasta las {$ultimo->format('H:i')}:59 del {$ultimo->format('d/m/Y')}.";
        }

        $sinResolver = Reclamo::query()
            ->where('convocatoria_id', $convocatoria->id)
            ->where('estado', EstadoReclamo::Presentado)
            ->whereHas('publicacion', fn ($consulta) => $consulta->where('etapa', EtapaDeResultados::Curricular))
            ->useWritePdo()
            ->count();

        if ($sinResolver > 0) {
            return $sinResolver === 1
                ? 'Hay 1 reclamo sin resolver de la evaluación curricular.'
                : "Hay {$sinResolver} reclamos sin resolver de la evaluación curricular.";
        }

        return null;
    }

    /**
     * Comprueba que la cuenta sea miembro vigente del comité de la convocatoria, con cualquier rol
     * del personal; la vigencia se relee del Primary en cada llamada.
     *
     * @throws AuthorizationException
     */
    public function comprobarComite(User $usuario, Convocatoria $convocatoria): void
    {
        $esMiembro = $usuario->rol->esPersonal()
            && $usuario->tenant_id === $convocatoria->tenant_id
            && $convocatoria->miembrosComite()->where('user_id', $usuario->id)->whereNull('reemplazado_en')->useWritePdo()->exists();

        if (! $esMiembro) {
            throw new AuthorizationException(self::NO_ES_DEL_COMITE);
        }
    }

    /**
     * Reclamo fundado que habilita corregir esta postulación en esta etapa fuera de su ventana
     * (R-109). Hasta la US5 no hay reclamos: devuelve siempre `null`.
     */
    public function reclamoQueHabilita(Postulacion $postulacion, EtapaDeResultados $etapa): ?Reclamo
    {
        return null;
    }

    private function motivoCurricular(Convocatoria $cronograma, CarbonImmutable $ahora): ?string
    {
        if ($cronograma->postulacion_cierre_en === null || $ahora < $cronograma->postulacion_cierre_en) {
            return 'La postulación todavía no cerró: la evaluación empieza después del cierre.';
        }

        return $this->motivoDeVentana('La evaluación curricular', $cronograma->curricular_inicio_en, $cronograma->curricular_fin_en, $ahora);
    }

    private function motivoDeVentana(string $nombre, ?CarbonImmutable $inicio, ?CarbonImmutable $fin, CarbonImmutable $ahora): ?string
    {
        if ($inicio === null) {
            return "{$nombre} todavía no tiene fecha de inicio.";
        }

        if ($ahora < $inicio) {
            $local = $inicio->setTimezone('America/Lima');

            return "{$nombre} empieza a las {$local->format('H:i')} del {$local->format('d/m/Y')}.";
        }

        if ($fin !== null && $ahora >= $fin) {
            $ultimo = $fin->setTimezone('America/Lima')->subMinute();

            return "{$nombre} terminó a las {$ultimo->format('H:i')}:59 del {$ultimo->format('d/m/Y')}.";
        }

        return null;
    }
}
