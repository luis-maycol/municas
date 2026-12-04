<?php

namespace App\Services;

use App\Enums\EstadoPostulacion;
use App\Enums\EstadoSustento;
use App\Enums\TipoBonificacion;
use App\Models\Convocatoria;
use App\Models\Postulacion;
use App\Models\Puesto;
use App\Models\VersionPostulacion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;

/**
 * Las postulaciones enviadas (no retiradas) de una convocatoria como las ve selección, para la
 * lista y la exportación (FR-030, FR-032, R-90). La identidad es la copia de la versión vigente
 * (FR-036), nunca la del perfil actual. Todo lee del Primary: la exportación se escribe cuando
 * `leer.primary` ya terminó. No decide quién puede verlas: eso es de `PostulacionPolicy`.
 */
class PostulacionesDeSeleccion
{
    /**
     * @return Builder<Postulacion>
     */
    public function enviadas(Convocatoria $convocatoria, ?Puesto $puesto = null): Builder
    {
        return Postulacion::query()
            ->useWritePdo()
            ->where('convocatoria_id', $convocatoria->id)
            ->where('estado', EstadoPostulacion::Enviada)
            ->when($puesto !== null, fn (Builder $consulta) => $consulta->where('puesto_vigente_id', $puesto?->id))
            ->with([
                'puestoVigente',
                'versionVigente' => fn (Relation $version) => $version->withCount([
                    'sustentos as sustentos_total',
                    'sustentos as sustentos_verificados' => fn (Builder $sustentos) => $sustentos->where('estado', EstadoSustento::Verificado),
                    'sustentos as sustentos_rechazados' => fn (Builder $sustentos) => $sustentos->where('estado', EstadoSustento::Rechazado),
                ]),
            ]);
    }

    /**
     * IDs de las postulaciones cuyo DNI o nombre copiado contiene el texto, sin distinguir
     * mayúsculas ni tildes. Se compara en PHP porque MySQL compara el texto de un JSON byte a
     * byte y el dominio no usa SQL crudo (Regla 1); solo se leen tres columnas.
     *
     * @return list<int>
     */
    public function coincidencias(Convocatoria $convocatoria, ?Puesto $puesto, string $buscar): array
    {
        $aguja = $this->normalizar($buscar);
        $vigentes = $this->enviadas($convocatoria, $puesto)->setEagerLoads([])->select('version_vigente_id');

        return array_values(VersionPostulacion::query()
            ->useWritePdo()
            ->whereIn('id', $vigentes)
            ->toBase()
            ->select(['postulacion_id', 'contenido->identidad->dni as dni', 'contenido->identidad->nombres as nombres'])
            ->get()
            ->filter(fn (object $fila): bool => str_contains($this->normalizar("{$fila->dni}"), $aguja) || str_contains($this->normalizar("{$fila->nombres}"), $aguja))
            ->map(fn (object $fila): int => (int) $fila->postulacion_id)
            ->all());
    }

    /**
     * Una fila de la lista. `ultimo_envio_en` viaja en UTC; la interfaz y el CSV lo muestran en
     * hora de Lima.
     *
     * @return array{id: int, codigo: string, dni: string, nombres: string, puesto: string, ultimo_envio_en: string, numero: int, bonificaciones: list<string>, sustentos: array{total: int, verificados: int, en_verificacion: int, rechazados: int}}
     */
    public function fila(Postulacion $postulacion): array
    {
        $version = $postulacion->versionVigente ?? throw new \LogicException("La postulación {$postulacion->codigo} está enviada sin versión vigente.");
        $total = (int) $version->getAttribute('sustentos_total');
        $verificados = (int) $version->getAttribute('sustentos_verificados');
        $rechazados = (int) $version->getAttribute('sustentos_rechazados');

        return [
            'id' => $postulacion->id,
            'codigo' => $postulacion->codigoVisible(),
            'dni' => (string) data_get($version->contenido, 'identidad.dni'),
            'nombres' => $postulacion->datos_suprimidos_en !== null
                ? ExpedienteEnviado::DATOS_ELIMINADOS
                : (string) data_get($version->contenido, 'identidad.nombres'),
            'puesto' => (string) $postulacion->puestoVigente?->cargo,
            'ultimo_envio_en' => $version->enviada_en->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'numero' => $version->numero,
            'bonificaciones' => array_values(array_filter([
                $version->bonificacion_discapacidad ? TipoBonificacion::Discapacidad->value : null,
                $version->bonificacion_ffaa ? TipoBonificacion::Ffaa->value : null,
            ])),
            'sustentos' => [
                'total' => $total,
                'verificados' => $verificados,
                'en_verificacion' => $total - $verificados - $rechazados,
                'rechazados' => $rechazados,
            ],
        ];
    }

    private function normalizar(string $texto): string
    {
        return Str::of($texto)->ascii()->lower()->squish()->toString();
    }
}
