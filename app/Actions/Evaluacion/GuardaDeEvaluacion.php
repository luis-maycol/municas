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
use App\Services\ResultadosDeEtapa;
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

    public function __construct(
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly ResultadosDeEtapa $resultados,
    ) {}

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

        return $this->motivoDeCorreccionSinPublicar($convocatoria, $publicacion);
    }

    /**
     * Un reclamo fundado de la evaluación curricular sin una publicación posterior bloquea la etapa
     * siguiente mientras los resultados actuales no sean los de la publicación vigente (FR-033,
     * R-109): el comité corrigió y falta el acta nueva y volver a publicar.
     */
    private function motivoDeCorreccionSinPublicar(Convocatoria $convocatoria, Publicacion $vigente): ?string
    {
        $fundadoSinRepublicar = Reclamo::query()
            ->where('convocatoria_id', $convocatoria->id)
            ->where('estado', EstadoReclamo::Fundado)
            ->whereHas('publicacion', fn ($consulta) => $consulta
                ->where('etapa', EtapaDeResultados::Curricular)
                ->where('numero', '>=', $vigente->numero))
            ->useWritePdo()
            ->exists();

        if (! $fundadoSinRepublicar) {
            return null;
        }

        $huellaPublicada = $vigente->acta()->useWritePdo()->value('huella_resultados');
        $huellaActual = $this->resultados->huella($this->resultados->instantanea($convocatoria, EtapaDeResultados::Curricular));

        return is_string($huellaPublicada) && hash_equals($huellaPublicada, $huellaActual)
            ? null
            : 'Hay correcciones de la evaluación curricular sin publicar: falta generar el acta nueva, subir su escaneo y publicar de nuevo antes de seguir.';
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
     * (R-109): del mismo postulante y convocatoria, de una publicación de esa etapa (los finales
     * habilitan también la entrevista y las bonificaciones de la curricular) y sin una publicación
     * posterior de la etapa del reclamo. Sin `reclamo_id`, o con uno que no sirve, devuelve `null`.
     */
    public function reclamoQueHabilita(Postulacion $postulacion, EtapaDeResultados $etapa, ?int $reclamoId): ?Reclamo
    {
        if ($reclamoId === null) {
            return null;
        }

        $reclamo = Reclamo::query()
            ->with('publicacion')
            ->where('convocatoria_id', $postulacion->convocatoria_id)
            ->where('postulacion_id', $postulacion->id)
            ->where('estado', EstadoReclamo::Fundado)
            ->useWritePdo()
            ->find($reclamoId);

        return $reclamo !== null && $this->habilita($reclamo, $etapa) ? $reclamo : null;
    }

    /**
     * Lo mismo, pero con un `reclamo_id` que no habilita responde 422 en `reclamo_id` en lugar de
     * ignorarlo: nadie corrige otra postulación con el reclamo de alguien más.
     *
     * @throws ValidationException
     */
    public function exigirReclamoSiSeIndico(Postulacion $postulacion, EtapaDeResultados $etapa, ?int $reclamoId): ?Reclamo
    {
        $reclamo = $this->reclamoQueHabilita($postulacion, $etapa, $reclamoId);

        if ($reclamoId !== null && $reclamo === null) {
            throw ValidationException::withMessages(['reclamo_id' => 'Este reclamo no permite corregir esta evaluación: debe estar fundado, ser de esta postulación y no tener una publicación posterior.']);
        }

        return $reclamo;
    }

    /**
     * El reclamo fundado que hoy permite corregir esta postulación en esta etapa, para que las
     * pantallas lo avisen y manden su `reclamo_id`. El más reciente si hay varios.
     */
    public function reclamoPendienteDeCorregir(Postulacion $postulacion, EtapaDeResultados $etapa): ?Reclamo
    {
        $fundados = Reclamo::query()
            ->with('publicacion')
            ->where('convocatoria_id', $postulacion->convocatoria_id)
            ->where('postulacion_id', $postulacion->id)
            ->where('estado', EstadoReclamo::Fundado)
            ->orderByDesc('id')
            ->useWritePdo()
            ->get();

        return $fundados->first(fn (Reclamo $reclamo): bool => $this->habilita($reclamo, $etapa));
    }

    /**
     * Los reclamos fundados de la convocatoria que hoy permiten corregir cada postulación en esta
     * etapa, por id de postulación (el más reciente si hay varios). Una sola consulta para las
     * listas, que avisan «Reclamo N.° … fundado: se puede corregir esta evaluación».
     *
     * @return array<int, Reclamo>
     */
    public function reclamosPendientesDeCorregir(Convocatoria $convocatoria, EtapaDeResultados $etapa): array
    {
        $porPostulacion = [];

        $fundados = Reclamo::query()
            ->with('publicacion')
            ->where('convocatoria_id', $convocatoria->id)
            ->where('estado', EstadoReclamo::Fundado)
            ->orderByDesc('id')
            ->useWritePdo()
            ->get();

        foreach ($fundados as $reclamo) {
            if (! isset($porPostulacion[$reclamo->postulacion_id]) && $this->habilita($reclamo, $etapa)) {
                $porPostulacion[$reclamo->postulacion_id] = $reclamo;
            }
        }

        return $porPostulacion;
    }

    private function habilita(Reclamo $reclamo, EtapaDeResultados $etapa): bool
    {
        $deLaPublicacion = $reclamo->publicacion;

        $alcanza = match ($etapa) {
            EtapaDeResultados::Curricular => [EtapaDeResultados::Curricular, EtapaDeResultados::Finales],
            EtapaDeResultados::Entrevista => [EtapaDeResultados::Entrevista, EtapaDeResultados::Finales],
            EtapaDeResultados::Finales => [EtapaDeResultados::Finales],
        };

        if (! in_array($deLaPublicacion->etapa, $alcanza, true)) {
            return false;
        }

        return ! Publicacion::query()
            ->where('convocatoria_id', $reclamo->convocatoria_id)
            ->where('etapa', $deLaPublicacion->etapa)
            ->where('numero', '>', $deLaPublicacion->numero)
            ->useWritePdo()
            ->exists();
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
