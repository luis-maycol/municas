<?php

namespace App\Http\Controllers;

use App\Contracts\FirmadorDocumental;
use App\Enums\EstadoPostulacion;
use App\Exceptions\ConstanciaNoEncontradaException;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\VersionPostulacion;
use App\Services\DatosDeConstancia;
use App\Services\HuellaDeExpediente;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use JsonException;

/**
 * Verificación pública de una constancia, a la que lleva su QR (FR-024, FR-026, SC-008, R-88).
 * Sin sesión: el middleware `municipalidad` de la ruta fija el tenant desde el identificador
 * corto, así que un código de otra municipalidad responde 404 sin leer entre municipalidades.
 * Recalcula la huella de cada versión desde su `contenido` y su sello, y dice si es la vigente,
 * si fue reemplazada o si la postulación se retiró. Nunca muestra nombres, DNI ni el contenido.
 * Si el contenido personal ya se suprimió por plazo (FR-040, R-98), comprueba solo el sello, que
 * cubre el código, el número, la hora del envío y la huella.
 */
class ConstanciaPublicaController extends Controller
{
    /** Caracteres de la huella que se muestran. */
    private const int HUELLA_ABREVIADA = 16;

    public function show(Municipalidad $municipalidad, string $codigo, HuellaDeExpediente $huella, FirmadorDocumental $firmador): Response
    {
        $postulacion = Postulacion::query()
            ->where('codigo', $codigo)
            ->where('ultima_version', '>', 0)
            ->with(['versiones', 'convocatoria'])
            ->first();

        throw_if($postulacion === null, ConstanciaNoEncontradaException::class);

        $versiones = $postulacion->versiones->sortByDesc('numero')->values();
        $vigente = $versiones->firstWhere('id', $postulacion->version_vigente_id) ?? $versiones->firstOrFail();

        $filas = $versiones->map(fn (VersionPostulacion $version): array => [
            'numero' => $version->numero,
            'enviada_en' => $version->enviada_en->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'huella' => substr($version->huella_expediente, 0, self::HUELLA_ABREVIADA),
            'estado' => $this->estado($postulacion, $version),
            'integridad' => $this->coincide($postulacion, $version, $huella, $firmador),
        ])->all();

        return Inertia::render('portal/constancia', [
            'municipalidad' => ['slug' => $municipalidad->slug, 'razon_social' => $municipalidad->razon_social],
            'convocatoria' => ['codigo' => $postulacion->convocatoria->codigo],
            'puesto' => (string) data_get($vigente->contenido, 'puesto.cargo', ''),
            'codigo' => $postulacion->codigoVisible(),
            'versiones' => $filas,
            'integridad' => collect($filas)->every(fn (array $fila): bool => $fila['integridad']),
        ]);
    }

    /**
     * `vigente`, `retirada` (la vigente de una postulación retirada) o `reemplazada`.
     */
    private function estado(Postulacion $postulacion, VersionPostulacion $version): string
    {
        if ($version->id !== $postulacion->version_vigente_id) {
            return 'reemplazada';
        }

        return $postulacion->estado === EstadoPostulacion::Retirada ? 'retirada' : 'vigente';
    }

    /**
     * El sello recalculado coincide y, mientras el contenido se conserve, también su huella.
     */
    private function coincide(Postulacion $postulacion, VersionPostulacion $version, HuellaDeExpediente $huella, FirmadorDocumental $firmador): bool
    {
        if ($postulacion->datos_suprimidos_en === null) {
            try {
                $recalculada = $huella->calcular($version->contenido);
            } catch (InvalidArgumentException|JsonException) {
                return false;
            }

            if (! hash_equals($version->huella_expediente, $recalculada)) {
                return false;
            }
        }

        return $version->sello !== null
            && $firmador->verificar(new DatosDeConstancia(
                codigo: $postulacion->codigo,
                numero: $version->numero,
                enviadaEn: $version->enviada_en,
                huella: $version->huella_expediente,
            ), $version->sello);
    }
}
