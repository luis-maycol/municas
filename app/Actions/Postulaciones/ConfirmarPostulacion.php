<?php

namespace App\Actions\Postulaciones;

use App\Contracts\FirmadorDocumental;
use App\Enums\EstadoPostulacion;
use App\Jobs\GenerarConstancia;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\VersionPostulacion;
use App\Services\Auditor;
use App\Services\CompletitudDelEnvio;
use App\Services\DatosDeConstancia;
use App\Services\HuellaDeExpediente;
use App\Services\RelojDeBaseDeDatos;
use App\Services\ResultadoDelEnvio;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Envía la postulación (FR-002 a FR-008, FR-024, R-83, R-84, R-86). La decisión del plazo la toma
 * una sola sentencia `INSERT ... SELECT ... WHERE` con `CURRENT_TIMESTAMP(6)` del Primary e
 * intervalo [inicio, cierre): si inserta 1 fila, el envío está en plazo; si inserta 0, se
 * rechaza. Nunca compara fechas en PHP ni bloquea la convocatoria.
 *
 * Corre en una transacción `READ COMMITTED` (`enLecturaConfirmada`) cuya primera sentencia
 * bloquea la fila de la propia postulación: dos envíos simultáneos se ordenan sin interbloqueo y
 * un reintento de una revisión ya enviada devuelve su versión sin evaluar el plazo (FR-007).
 * `UNIQUE (postulacion_id, revision)` y `UNIQUE (postulacion_id, numero)` sostienen la
 * idempotencia aunque otra petición gane la carrera.
 *
 * Único archivo de la feature con SQL crudo (lista cerrada de tests/Arch/AislamientoTest.php): el
 * Global Scope no actúa sobre él, así que filtra `tenant_id` de forma explícita.
 */
class ConfirmarPostulacion
{
    private const string INSERTAR_VERSION = <<<'SQL'
        INSERT INTO versiones_postulacion
            (tenant_id, postulacion_id, numero, revision, puesto_id, enviada_en, contenido,
             huella_expediente, ip, bonificacion_discapacidad, bonificacion_ffaa, created_at)
        SELECT p.tenant_id, p.id, p.ultima_version + 1, p.revision, p.puesto_id, CURRENT_TIMESTAMP(6),
               ?, ?, ?, ?, ?, CURRENT_TIMESTAMP(6)
        FROM postulaciones p
        JOIN convocatorias c ON c.id = p.convocatoria_id AND c.tenant_id = p.tenant_id
        JOIN municipalidades m ON m.id = c.tenant_id
        WHERE p.id = ? AND p.tenant_id = ? AND p.postulante_id = ? AND p.revision = ?
          AND c.estado IN ('publicada', 'en_postulacion')
          AND c.postulacion_inicio_en <= CURRENT_TIMESTAMP(6)
          AND CURRENT_TIMESTAMP(6) < c.postulacion_cierre_en
          AND m.estado = 'activa'
        SQL;

    /** Formato de las columnas `DATETIME(6)` al escribirlas con el constructor de consultas. */
    private const string FORMATO_MICROSEGUNDOS = 'Y-m-d H:i:s.u';

    public function __construct(
        private readonly HuellaDeExpediente $huella,
        private readonly CompletitudDelEnvio $completitud,
        private readonly FirmadorDocumental $firmador,
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly Auditor $auditor,
    ) {}

    /**
     * Transacción `READ COMMITTED` para las escrituras de la postulación (R-84): las lecturas de
     * la convocatoria y de la municipalidad son consistentes y sin candados compartidos, así que
     * una prórroga o una suspensión no esperan a los envíos del pico. MySQL no permite cambiar el
     * nivel dentro de una transacción abierta (p. ej. la de RefreshDatabase en las pruebas): en
     * ese caso se usa la transacción tal como está.
     *
     * @template TResultado
     *
     * @param  Closure(): TResultado  $trabajo
     * @return TResultado
     */
    public static function enLecturaConfirmada(Closure $trabajo): mixed
    {
        $conexion = DB::connection();

        if ($conexion->transactionLevel() === 0) {
            $conexion->statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        }

        return $conexion->transaction($trabajo);
    }

    public function ejecutar(Postulacion $postulacion, int $revision, string $ip): ResultadoDelEnvio
    {
        // Reintento de un envío ya aceptado: antes de validar nada (FR-007).
        $repetido = $this->versionDeLaRevision($postulacion, $revision);

        if ($repetido !== null) {
            return ResultadoDelEnvio::repetido($repetido, $postulacion->estado === EstadoPostulacion::Retirada);
        }

        $resultado = self::enLecturaConfirmada(fn (): ?ResultadoDelEnvio => $this->registrar($postulacion, $revision, $ip));

        if ($resultado !== null) {
            return $resultado;
        }

        // 0 filas: la sentencia ya decidió. Se relee del Primary solo para redactar el motivo y el
        // rechazo por plazo se audita fuera de la transacción (FR-003, FR-035).
        $motivo = $this->motivoDelRechazo($postulacion, $revision);

        if ($motivo->tipo === ResultadoDelEnvio::FUERA_DE_PLAZO) {
            $this->auditor->registrar('postulacion.rechazada_por_plazo', $postulacion, ['codigo' => $postulacion->codigo]);
        }

        return $motivo;
    }

    /**
     * Dentro de la transacción: el resultado, o nulo si la sentencia del plazo no insertó nada.
     */
    private function registrar(Postulacion $postulacion, int $revision, string $ip): ?ResultadoDelEnvio
    {
        // Primera sentencia: la fila de la postulación, nunca la de la convocatoria (R-84).
        $bloqueada = Postulacion::query()->useWritePdo()->whereKey($postulacion->id)->lockForUpdate()->firstOrFail();
        $repetido = $this->versionDeLaRevision($bloqueada, $revision);

        if ($repetido !== null) {
            return ResultadoDelEnvio::repetido($repetido, $bloqueada->estado === EstadoPostulacion::Retirada);
        }

        if ($bloqueada->revision !== $revision) {
            return ResultadoDelEnvio::revisionCambiada();
        }

        $postulante = $bloqueada->postulante;
        $this->completitud->validar($bloqueada, $postulante);

        $contenido = $this->huella->contenido($bloqueada, $postulante);

        try {
            $insertadas = DB::connection()->affectingStatement(self::INSERTAR_VERSION, [
                json_encode($contenido, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                $this->huella->calcular($contenido),
                $ip,
                0,
                0,
                $bloqueada->id,
                $bloqueada->tenant_id,
                $bloqueada->postulante_id,
                $revision,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Otra petición ganó la carrera: su versión de esta revisión, u otra con el mismo número.
            $existente = $this->versionDeLaRevision($bloqueada, $revision);

            return $existente === null
                ? ResultadoDelEnvio::otraVersion()
                : ResultadoDelEnvio::repetido($existente, $bloqueada->estado === EstadoPostulacion::Retirada);
        }

        if ($insertadas === 0) {
            return null;
        }

        $version = $this->sellar($bloqueada, $revision);
        $this->registrarVersion($bloqueada, $version);

        return ResultadoDelEnvio::aceptado($version, $bloqueada->codigoVisible());
    }

    /**
     * Lee la versión insertada del Primary y guarda su sello, que cubre lo que fijó la BD
     * (número y hora del envío) junto con la huella (R-86, Regla 9).
     */
    private function sellar(Postulacion $postulacion, int $revision): VersionPostulacion
    {
        $version = $this->versionDeLaRevision($postulacion, $revision) ?? throw new LogicException('La versión recién insertada no se pudo leer.');

        $sello = $this->firmador->sellar(new DatosDeConstancia(
            codigo: $postulacion->codigo,
            numero: $version->numero,
            enviadaEn: $version->enviada_en,
            huella: $version->huella_expediente,
        ))->valor;

        VersionPostulacion::query()->whereKey($version->id)->whereNull('sello')->update(['sello' => $sello]);

        $version->forceFill(['sello' => $sello])->syncOriginalAttribute('sello');

        return $version;
    }

    /**
     * Sustentos de la versión, estado de la postulación, auditoría y constancia en cola.
     */
    private function registrarVersion(Postulacion $postulacion, VersionPostulacion $version): void
    {
        $sustentos = $postulacion->sustentos()->whereNull('desvinculado_en')->whereNull('borrado_en')->pluck('id')->all();

        if ($sustentos !== []) {
            $version->sustentos()->attach($sustentos);
        }

        $enviadaEn = $version->enviada_en->format(self::FORMATO_MICROSEGUNDOS);
        $anterior = $postulacion->ultima_version;

        $actualizadas = Postulacion::query()
            ->whereKey($postulacion->id)
            ->where('ultima_version', $anterior)
            ->update([
                'estado' => EstadoPostulacion::Enviada,
                'ultima_version' => $version->numero,
                'version_vigente_id' => $version->id,
                'puesto_vigente_id' => $version->puesto_id,
                'revision_enviada' => $version->revision,
                'primer_envio_en' => $postulacion->primer_envio_en?->format(self::FORMATO_MICROSEGUNDOS) ?? $enviadaEn,
                'ultimo_envio_en' => $enviadaEn,
                'retirada_en' => null,
            ]);

        if ($actualizadas !== 1) {
            throw new LogicException('La postulación cambió durante su propio envío.');
        }

        $this->auditor->registrar('postulacion.enviada', $postulacion, [
            'codigo' => $postulacion->codigo,
            'numero' => $version->numero,
        ]);

        GenerarConstancia::dispatch($postulacion->tenant_id, $version->id);
    }

    private function versionDeLaRevision(Postulacion $postulacion, int $revision): ?VersionPostulacion
    {
        return $postulacion->versiones()->useWritePdo()->where('revision', $revision)->first();
    }

    /**
     * Motivo de un envío que no insertó nada, con la hora de la BD leída después (R-84).
     */
    private function motivoDelRechazo(Postulacion $postulacion, int $revision): ResultadoDelEnvio
    {
        $releida = Postulacion::query()->useWritePdo()->findOrFail($postulacion->id);

        if ($releida->revision !== $revision) {
            return ResultadoDelEnvio::revisionCambiada();
        }

        $convocatoria = Convocatoria::query()->useWritePdo()->findOrFail($releida->convocatoria_id);
        $municipalidad = Municipalidad::query()->useWritePdo()->findOrFail($releida->tenant_id);

        return ResultadoDelEnvio::porDisponibilidad($convocatoria, $municipalidad, $this->reloj->ahora()) ?? ResultadoDelEnvio::noRegistrado();
    }
}
