<?php

namespace App\Services;

use App\Models\Convocatoria;
use Carbon\CarbonImmutable;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Stringable;
use League\Flysystem\Config;
use League\Flysystem\UnableToCopyFile;
use League\Flysystem\UnableToReadFile;
use RuntimeException;

/**
 * Puerto del almacenamiento de documentos (Principio V, R-67, R-68, contracts/servicios-y-
 * trabajos.md): el único lugar que conoce el disco `archivos`, las claves y las URL temporales.
 * Los PDF nunca pasan por PHP al subirse ni al descargarse (Regla 4): se usan URL prefirmadas.
 *
 * El vencimiento de las URL sale de `REQUEST_TIME` de PHP, no de la BD ni de `now()`: no es hora
 * de negocio (el proveedor firma con la hora de PHP de todos modos) y leer la BD en cada
 * descarga del pico sería una consulta extra (Complexity Tracking de plan.md).
 */
class AlmacenDeDocumentos
{
    private const string DISCO = 'archivos';

    /**
     * `tenants/{tenant_id}/convocatorias/{convocatoria_id}/{uuid}.pdf` (Regla 4).
     */
    public function claveNueva(Convocatoria $convocatoria): string
    {
        return "tenants/{$convocatoria->tenant_id}/convocatorias/{$convocatoria->id}/".Str::uuid()->toString().'.pdf';
    }

    /**
     * URL prefirmada para el `PUT` directo del navegador, con las cabeceras que debe enviar. Vence
     * a los `subida_minutos` de la petición.
     *
     * @return array{url: string, headers: array<string, string>, vence_en: CarbonImmutable}
     */
    public function urlDeSubida(string $clave, int $tamanoBytes): array
    {
        $venceEn = $this->horaDeLaPeticion()->addMinutes((int) config('municas.subida_minutos'));

        // El tamaño declarado entra en la firma: R2 rechaza un archivo de otro tamaño.
        $firmada = $this->disco()->temporaryUploadUrl($clave, $venceEn, ['ContentType' => 'application/pdf', 'ContentLength' => $tamanoBytes]);
        $cabeceras = [];

        foreach ((array) ($firmada['headers'] ?? []) as $nombre => $valor) {
            // El navegador pone `Host` y `Content-Length` por su cuenta y no deja fijarlas.
            if (in_array(strtolower((string) $nombre), ['host', 'content-length'], true)) {
                continue;
            }

            $cabeceras[(string) $nombre] = is_array($valor) ? implode(', ', array_map(strval(...), $valor)) : (string) $valor;
        }

        return [
            'url' => (string) $firmada['url'],
            'headers' => ['Content-Type' => 'application/pdf', ...$cabeceras],
            'vence_en' => $venceEn,
        ];
    }

    /**
     * URL temporal de descarga que el navegador recibe en una redirección (R-68, R-88). R2
     * responde con el tipo y la disposición firmados en la URL: `inline` para que el PDF se abra
     * en el navegador en vez de descargarse, con `$nombre` (sin extensión) como nombre visible.
     */
    public function urlDeDescarga(string $clave, string $nombre): string
    {
        return $this->disco()->temporaryUrl(
            $clave,
            $this->horaDeLaPeticion()->addMinutes((int) config('municas.descarga_minutos')),
            [
                'ResponseContentDisposition' => $this->disposicionEnLinea($nombre),
                'ResponseContentType' => 'application/pdf',
            ],
        );
    }

    /**
     * Escribe un PDF que genera el propio sistema. Solo lo usa la constancia (R-88, Complexity
     * Tracking de plan.md): los PDF de los usuarios nunca pasan por PHP (Regla 4).
     */
    public function guardar(string $clave, string $contenido): void
    {
        if (! $this->disco()->put($clave, $contenido, ['ContentType' => 'application/pdf'])) {
            throw new RuntimeException("No se pudo guardar el archivo {$clave}.");
        }
    }

    /**
     * `inline; filename="…"` con el nombre visible saneado (RFC 6266): sin controles, comillas
     * ni barras. Si el nombre no es ASCII, `filename` lleva su versión ASCII y `filename*`, el
     * nombre en UTF-8 codificado (RFC 8187).
     */
    private function disposicionEnLinea(string $nombre): string
    {
        $visible = Str::of($nombre)
            ->replaceMatches('/[\x00-\x1F\x7F"]/u', '')
            ->replace(['/', '\\'], '-')
            ->squish()
            ->whenEmpty(fn (): Stringable => Str::of('documento'))
            ->append('.pdf')
            ->toString();

        $ascii = Str::of(Str::ascii($visible))->replaceMatches('/[^\x20-\x7E]|%/', '')->squish()->toString();
        $disposicion = 'inline; filename="'.$ascii.'"';

        return $ascii === $visible ? $disposicion : $disposicion."; filename*=UTF-8''".rawurlencode($visible);
    }

    /**
     * Tamaño real en bytes, o nulo si el objeto no existe.
     */
    public function tamano(string $clave): ?int
    {
        return $this->disco()->exists($clave) ? $this->disco()->size($clave) : null;
    }

    /**
     * Flujo de lectura del objeto, para recorrerlo por partes sin cargarlo en memoria; nulo si
     * no se pudo abrir. Quien lo abre lo cierra.
     *
     * @return resource|null
     */
    public function abrir(string $clave)
    {
        try {
            $flujo = $this->disco()->readStream($clave);
        } catch (UnableToReadFile) {
            return null;
        }

        return is_resource($flujo) ? $flujo : null;
    }

    /**
     * Copia un objeto dentro del propio almacenamiento, sin pasar los bytes por PHP y sin conservar
     * su ACL (`retain_visibility = false`, R-87). Falso si el origen no existe o no se pudo copiar.
     */
    public function copiar(string $origen, string $destino): bool
    {
        try {
            $this->disco()->getDriver()->copy($origen, $destino, [Config::OPTION_RETAIN_VISIBILITY => false]);
        } catch (UnableToCopyFile) {
            return false;
        }

        return true;
    }

    /**
     * Solo pendientes, rechazados o de borradores eliminados (R-67).
     */
    public function borrar(string $clave): void
    {
        $this->disco()->delete($clave);
    }

    private function horaDeLaPeticion(): CarbonImmutable
    {
        return CarbonImmutable::createFromTimestamp((int) ($_SERVER['REQUEST_TIME'] ?? time()), 'UTC');
    }

    private function disco(): FilesystemAdapter
    {
        return Storage::disk(self::DISCO);
    }
}
