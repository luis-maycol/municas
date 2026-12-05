<?php

namespace App\Jobs;

use App\Enums\EstadoSustento;
use App\Jobs\Concerns\ConTenant;
use App\Models\Sustento;
use App\Services\AlmacenDeDocumentos;
use App\Services\Auditor;
use App\Services\InspeccionDePdf;
use App\Services\InspectorDePdf;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Verifica un sustento subido directo al almacenamiento (FR-015, R-87, Regla 4), en la cola
 * `cola_verificacion`. Primero lo copia a una clave nueva que nunca se firmó para subir y borra la
 * original: una escritura tardía con la URL prefirmada no puede cambiar el expediente. Después
 * inspecciona la copia por partes con `InspectorDePdf`: tamaño de hasta `sustento_max_bytes`,
 * `%PDF-` al inicio, sin contraseña, `%%EOF` al final y el SHA-256 igual al que declaró el
 * navegador. Queda `verificado` (con tamaño, huella y páginas) o `rechazado` con un motivo claro,
 * y el objeto rechazado se borra. Un sustento que ya no está `subido` no se toca. La auditoría
 * identifica la postulación por su código, sin datos personales (FR-035).
 */
class VerificarSustento implements ShouldDispatchAfterCommit, ShouldQueue
{
    use ConTenant, Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** Tope de la columna `paginas` (SMALLINT UNSIGNED). */
    private const int MAXIMO_DE_PAGINAS = 65535;

    public function __construct(int $tenantId, public readonly int $sustentoId)
    {
        $this->tenantId = $tenantId;
        $this->onQueue((string) config('municas.cola_verificacion'));
    }

    /**
     * Espera creciente entre intentos (segundos).
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function handle(AlmacenDeDocumentos $almacen, InspectorDePdf $inspector, RelojDeBaseDeDatos $reloj, Auditor $auditor): void
    {
        $sustento = Sustento::query()->useWritePdo()->with('postulacion.convocatoria')->find($this->sustentoId);

        if ($sustento === null || $sustento->estado !== EstadoSustento::Subido) {
            return;
        }

        $original = $sustento->clave;
        $copia = $almacen->claveNueva($sustento->postulacion->convocatoria);

        if (! $almacen->copiar($original, $copia)) {
            $this->rechazar($sustento, 'El archivo no llegó al almacenamiento. Súbelo otra vez.', $almacen, $auditor);

            return;
        }

        $movido = Sustento::query()
            ->whereKey($sustento->id)
            ->where('estado', EstadoSustento::Subido)
            ->where('clave', $original)
            ->update(['clave' => $copia]);

        if ($movido === 0) {
            $almacen->borrar($copia);

            return;
        }

        $almacen->borrar($original);
        $sustento->clave = $copia;

        $inspeccion = $inspector->inspeccionar($copia);
        $motivo = $this->motivoDeRechazo($sustento, $inspeccion);

        if ($motivo !== null || $inspeccion === null) {
            $this->rechazar($sustento, $motivo ?? 'El archivo no llegó al almacenamiento. Súbelo otra vez.', $almacen, $auditor);

            return;
        }

        $verificado = Sustento::query()
            ->whereKey($sustento->id)
            ->where('estado', EstadoSustento::Subido)
            ->update([
                'estado' => EstadoSustento::Verificado,
                'tamano_bytes' => $inspeccion->tamano,
                'sha256' => $inspeccion->sha256,
                'paginas' => $inspeccion->paginas === null ? null : min($inspeccion->paginas, self::MAXIMO_DE_PAGINAS),
                'verificado_en' => $reloj->expresionAhora(),
            ]);

        if ($verificado === 1) {
            $auditor->registrar('sustento.verificado', $sustento, [
                'codigo' => $sustento->postulacion->codigo,
                'sustento_id' => $sustento->id,
            ], $this->tenantId, sinActor: true);
        }
    }

    private function motivoDeRechazo(Sustento $sustento, ?InspeccionDePdf $inspeccion): ?string
    {
        $maximo = (int) config('municas.sustento_max_bytes');

        return match (true) {
            $inspeccion === null => 'El archivo no llegó al almacenamiento. Súbelo otra vez.',
            $inspeccion->tamano > $maximo => 'El archivo supera el tamaño máximo de '.intdiv($maximo, 1048576).' MB.',
            ! $inspeccion->cabecera_valida => 'El archivo no es un PDF.',
            $inspeccion->cifrado => 'El PDF tiene contraseña. Súbelo sin contraseña.',
            ! $inspeccion->fin_valido => 'El PDF está incompleto o dañado. Súbelo otra vez.',
            ! hash_equals($sustento->sha256_declarado, $inspeccion->sha256) => 'El archivo cambió durante la subida. Súbelo otra vez.',
            default => null,
        };
    }

    private function rechazar(Sustento $sustento, string $motivo, AlmacenDeDocumentos $almacen, Auditor $auditor): void
    {
        $rechazado = Sustento::query()
            ->whereKey($sustento->id)
            ->where('estado', EstadoSustento::Subido)
            ->update(['estado' => EstadoSustento::Rechazado, 'motivo_rechazo' => $motivo]);

        if ($rechazado === 0) {
            return;
        }

        $almacen->borrar($sustento->clave);

        $auditor->registrar('sustento.rechazado', $sustento, [
            'codigo' => $sustento->postulacion->codigo,
            'sustento_id' => $sustento->id,
            'motivo' => $motivo,
        ], $this->tenantId, sinActor: true);
    }
}
