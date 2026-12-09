<?php

namespace App\Actions\Postulaciones;

use App\Contracts\FirmadorDocumental;
use App\Enums\EstadoPostulacion;
use App\Enums\TipoBonificacion;
use App\Jobs\GenerarConstancia;
use App\Models\Aceptacion;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\VersionPostulacion;
use App\Notifications\PostulacionRecibida;
use App\Services\AceptacionDeclarada;
use App\Services\Auditor;
use App\Services\CompletitudDelEnvio;
use App\Services\CuentasDePostulantes;
use App\Services\DatosDeConstancia;
use App\Services\DeclaracionRequerida;
use App\Services\HuellaDeExpediente;
use App\Services\RelojDeBaseDeDatos;
use App\Services\ResultadoDelEnvio;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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
 * Lo aceptado (declaraciones de ley, formatos y consentimiento) se compara con lo vigente antes de
 * la sentencia y, con la versión insertada, se registra en `aceptaciones` con la hora del envío y
 * la IP (FR-019 a FR-021, R-89).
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
        private readonly CuentasDePostulantes $cuentas,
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

    /**
     * @param  list<AceptacionDeclarada>  $aceptaciones
     *
     * @throws ValidationException en `completitud` o `aceptaciones`
     */
    public function ejecutar(Postulacion $postulacion, int $revision, array $aceptaciones, string $ip): ResultadoDelEnvio
    {
        // Reintento de un envío ya aceptado: antes de validar nada (FR-007).
        $repetido = $this->versionDeLaRevision($postulacion, $revision);

        if ($repetido !== null) {
            return ResultadoDelEnvio::repetido($repetido, $postulacion->estado === EstadoPostulacion::Retirada);
        }

        $resultado = self::enLecturaConfirmada(fn (): ?ResultadoDelEnvio => $this->registrar($postulacion, $revision, $aceptaciones, $ip));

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
     *
     * @param  list<AceptacionDeclarada>  $aceptaciones
     */
    private function registrar(Postulacion $postulacion, int $revision, array $aceptaciones, string $ip): ?ResultadoDelEnvio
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
        $aceptadas = $this->completitud->aceptaciones($bloqueada, $aceptaciones);

        $contenido = $this->huella->contenido($bloqueada, $postulante, $aceptadas);

        try {
            $insertadas = DB::connection()->affectingStatement(self::INSERTAR_VERSION, [
                json_encode($contenido, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                $this->huella->calcular($contenido),
                $ip,
                (int) in_array(TipoBonificacion::Discapacidad->value, array_column($contenido['bonificaciones'], 'tipo'), true),
                (int) in_array(TipoBonificacion::Ffaa->value, array_column($contenido['bonificaciones'], 'tipo'), true),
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
        $this->registrarAceptaciones($bloqueada, $version, $aceptadas, $ip);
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
     * Una fila inmutable por cada aceptación, con la hora del envío que fijó la BD, la IP y la
     * huella de lo aceptado (FR-021, R-89), en una sola sentencia con `tenant_id` explícito.
     *
     * @param  list<DeclaracionRequerida>  $aceptadas
     */
    private function registrarAceptaciones(Postulacion $postulacion, VersionPostulacion $version, array $aceptadas, string $ip): void
    {
        $aceptadaEn = $version->enviada_en->format(self::FORMATO_MICROSEGUNDOS);

        Aceptacion::query()->insert(array_map(fn (DeclaracionRequerida $aceptada): array => [
            'tenant_id' => $postulacion->tenant_id,
            'version_postulacion_id' => $version->id,
            'postulante_id' => $postulacion->postulante_id,
            'tipo' => $aceptada->tipo->value,
            'texto_legal_id' => $aceptada->esFormato() ? null : $aceptada->referencia,
            'documento_convocatoria_id' => $aceptada->esFormato() ? $aceptada->referencia : null,
            'sha256_contenido' => $aceptada->sha256,
            'aceptada_en' => $aceptadaEn,
            'ip' => $ip,
        ], $aceptadas));
    }

    /**
     * Sustentos de la versión, estado de la postulación, auditoría, constancia en cola y, solo en el
     * primer envío, el aviso «Postulación recibida» (feature 007, FR-001), encolado después del commit.
     */
    private function registrarVersion(Postulacion $postulacion, VersionPostulacion $version): void
    {
        $sustentos = $postulacion->sustentosDelExpediente()->modelKeys();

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

        $this->auditarEnvio($postulacion, $version, $anterior);

        GenerarConstancia::dispatch($postulacion->tenant_id, $version->id);

        if ($anterior === 0) {
            $this->cuentas->cuentaDe($postulacion)?->notify(new PostulacionRecibida($postulacion->tenant_id, $postulacion->id));
        }
    }

    /**
     * Primer envío (`postulacion.enviada`), corrección de una enviada (`postulacion.corregida`) o
     * reenvío tras un retiro (`postulacion.reenviada`), con el número anterior y el nuevo y, si
     * cambió, el puesto anterior y el nuevo (FR-008a, FR-010a, FR-035). `$postulacion` es la fila
     * bloqueada, aún con el estado y el puesto vigente anteriores. Sin DNI, nombres ni contenido.
     */
    private function auditarEnvio(Postulacion $postulacion, VersionPostulacion $version, int $numeroAnterior): void
    {
        if ($numeroAnterior === 0) {
            $this->auditor->registrar('postulacion.enviada', $postulacion, ['codigo' => $postulacion->codigo, 'numero' => $version->numero]);

            return;
        }

        $detalle = ['codigo' => $postulacion->codigo, 'numero_anterior' => $numeroAnterior, 'numero_nuevo' => $version->numero];

        if ($postulacion->puesto_vigente_id !== null && $postulacion->puesto_vigente_id !== $version->puesto_id) {
            $detalle += ['puesto_anterior_id' => $postulacion->puesto_vigente_id, 'puesto_nuevo_id' => $version->puesto_id];
        }

        $this->auditor->registrar($postulacion->estado === EstadoPostulacion::Retirada ? 'postulacion.reenviada' : 'postulacion.corregida', $postulacion, $detalle);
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
