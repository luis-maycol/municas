<?php

namespace App\Actions\Reclamos;

use App\Actions\Postulaciones\ConfirmarPostulacion;
use App\Models\Postulacion;
use App\Models\Publicacion;
use App\Models\Reclamo;
use App\Models\ResultadoPublicado;
use App\Services\Auditor;
use App\Services\RelojDeBaseDeDatos;
use App\Services\ResultadoDelReclamo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Registra el reclamo de un postulante sobre una publicación (FR-029, FR-030, SC-004, R-108). Sigue
 * el patrón de `ConfirmarPostulacion`: una sola sentencia `INSERT ... SELECT ... WHERE` con
 * `CURRENT_TIMESTAMP(6)` del Primary decide si el reclamo llegó en plazo (intervalo [inicio, fin)),
 * si la publicación es la vigente de su etapa y si la postulación puede reclamar. Si inserta 1
 * fila, está en plazo; si inserta 0, se rechaza y una consulta de diagnóstico explica el motivo.
 * Nunca compara fechas en PHP ni bloquea la publicación.
 *
 * Corre en una transacción `READ COMMITTED` (`enLecturaConfirmada`). `UNIQUE (publicacion_id,
 * postulacion_id)` sostiene la idempotencia aunque otra petición gane la carrera: el reclamo ya
 * presentado se devuelve. El rechazo por plazo se audita después del `ROLLBACK`.
 *
 * Única acción nueva con SQL crudo (lista cerrada de tests/Arch/AislamientoTest.php): el Global
 * Scope no actúa sobre él, así que filtra `tenant_id` de forma explícita en cada tabla.
 */
class RegistrarReclamo
{
    private const string INSERTAR_RECLAMO = <<<'SQL'
        INSERT INTO reclamos
            (tenant_id, convocatoria_id, publicacion_id, postulacion_id, texto, presentado_en, estado, created_at, updated_at)
        SELECT p.tenant_id, p.convocatoria_id, p.id, rp.postulacion_id, ?, CURRENT_TIMESTAMP(6), 'presentado',
               CURRENT_TIMESTAMP(6), CURRENT_TIMESTAMP(6)
        FROM resultados_publicados rp
        JOIN publicaciones p ON p.id = rp.publicacion_id AND p.tenant_id = rp.tenant_id
        JOIN postulaciones po ON po.id = rp.postulacion_id AND po.tenant_id = p.tenant_id
        WHERE p.id = ? AND p.tenant_id = ? AND rp.postulacion_id = ? AND po.postulante_id = ?
          AND rp.puede_reclamar = 1
          AND p.numero = (
              SELECT MAX(vigente.numero) FROM publicaciones vigente
              WHERE vigente.tenant_id = p.tenant_id AND vigente.convocatoria_id = p.convocatoria_id AND vigente.etapa = p.etapa
          )
          AND p.reclamos_inicio_en IS NOT NULL AND p.reclamos_fin_en IS NOT NULL
          AND p.reclamos_inicio_en <= CURRENT_TIMESTAMP(6)
          AND CURRENT_TIMESTAMP(6) < p.reclamos_fin_en
        SQL;

    public function __construct(
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly Auditor $auditor,
    ) {}

    public function ejecutar(Postulacion $postulacion, Publicacion $publicacion, string $texto): ResultadoDelReclamo
    {
        $repetido = $this->reclamoExistente($postulacion, $publicacion);

        if ($repetido !== null) {
            return ResultadoDelReclamo::repetido($repetido);
        }

        $resultado = ConfirmarPostulacion::enLecturaConfirmada(fn (): ?ResultadoDelReclamo => $this->registrar($postulacion, $publicacion, $texto));

        if ($resultado !== null) {
            return $resultado;
        }

        // 0 filas: la sentencia ya decidió. Se relee del Primary solo para redactar el motivo y el
        // rechazo por plazo se audita fuera de la transacción.
        $motivo = $this->motivoDelRechazo($postulacion, $publicacion);

        if ($motivo->tipo === ResultadoDelReclamo::FUERA_DE_PLAZO) {
            $this->auditor->registrar('reclamo.rechazado_por_plazo', $postulacion, [
                'codigo' => $postulacion->codigo,
                'etapa' => $publicacion->etapa->value,
                'publicacion_numero' => $publicacion->numero,
            ]);
        }

        return $motivo;
    }

    /**
     * Dentro de la transacción: el resultado, o nulo si la sentencia del plazo no insertó nada.
     */
    private function registrar(Postulacion $postulacion, Publicacion $publicacion, string $texto): ?ResultadoDelReclamo
    {
        try {
            $insertadas = DB::connection()->affectingStatement(self::INSERTAR_RECLAMO, [
                $texto,
                $publicacion->id,
                $postulacion->tenant_id,
                $postulacion->id,
                $postulacion->postulante_id,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Otra petición ganó la carrera: su reclamo es el que vale.
            $existente = $this->reclamoExistente($postulacion, $publicacion);

            return $existente === null ? null : ResultadoDelReclamo::repetido($existente);
        }

        if ($insertadas === 0) {
            return null;
        }

        $reclamo = $this->reclamoExistente($postulacion, $publicacion);

        if ($reclamo === null) {
            return null;
        }

        $this->auditor->registrar('reclamo.presentado', $reclamo, [
            'codigo' => $postulacion->codigo,
            'etapa' => $publicacion->etapa->value,
            'publicacion_numero' => $publicacion->numero,
        ]);

        return ResultadoDelReclamo::aceptado($reclamo);
    }

    private function reclamoExistente(Postulacion $postulacion, Publicacion $publicacion): ?Reclamo
    {
        return Reclamo::query()
            ->where('publicacion_id', $publicacion->id)
            ->where('postulacion_id', $postulacion->id)
            ->useWritePdo()
            ->first();
    }

    /**
     * Por qué la sentencia no insertó nada, con la hora de la BD leída ahora.
     */
    private function motivoDelRechazo(Postulacion $postulacion, Publicacion $publicacion): ResultadoDelReclamo
    {
        $actual = Publicacion::query()->useWritePdo()->find($publicacion->id);

        if ($actual === null) {
            return ResultadoDelReclamo::publicacionNoVigente();
        }

        $esLaVigente = ! Publicacion::query()
            ->where('convocatoria_id', $actual->convocatoria_id)
            ->where('etapa', $actual->etapa)
            ->where('numero', '>', $actual->numero)
            ->useWritePdo()
            ->exists();

        if (! $esLaVigente) {
            return ResultadoDelReclamo::publicacionNoVigente();
        }

        $fila = ResultadoPublicado::query()
            ->where('publicacion_id', $actual->id)
            ->where('postulacion_id', $postulacion->id)
            ->useWritePdo()
            ->first();

        if ($fila === null || ! $fila->puede_reclamar) {
            return ResultadoDelReclamo::sinDerecho();
        }

        $existente = $this->reclamoExistente($postulacion, $actual);

        if ($existente !== null) {
            return ResultadoDelReclamo::repetido($existente);
        }

        return ResultadoDelReclamo::fueraDePlazo($this->mensajeDePlazo($actual));
    }

    private function mensajeDePlazo(Publicacion $publicacion): string
    {
        $inicio = $publicacion->reclamos_inicio_en?->setTimezone('America/Lima');
        $fin = $publicacion->reclamos_fin_en?->setTimezone('America/Lima');

        if ($inicio === null || $fin === null) {
            return 'Esta publicación no tiene plazo de reclamos.';
        }

        $ultimo = $fin->subSecond();

        if ($this->reloj->ahora() < $publicacion->reclamos_inicio_en) {
            return "El plazo para reclamar abre el {$inicio->format('d/m/Y')} a las {$inicio->format('H:i')} y cierra el {$ultimo->format('d/m/Y')} a las {$ultimo->format('H:i:s')}.";
        }

        return "Los reclamos se recibieron hasta las {$ultimo->format('H:i:s')} del {$ultimo->format('d/m/Y')}.";
    }
}
