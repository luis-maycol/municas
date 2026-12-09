<?php

namespace App\Console\Commands;

use App\Enums\EstadoReclamo;
use App\Models\Aceptacion;
use App\Models\Evaluacion;
use App\Models\MarcaRequisito;
use App\Models\Postulacion;
use App\Models\Reclamo;
use App\Models\ResultadoPublicado;
use App\Models\Sustento;
use App\Models\VersionPostulacion;
use App\Services\AlmacenDeDocumentos;
use App\Services\Auditor;
use App\Services\MunicipalidadActual;
use App\Services\RelojDeBaseDeDatos;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Suprime el contenido personal de las postulaciones enviadas de cuentas eliminadas, cumplidos
 * `postulaciones_retencion_anios` años desde el cierre de la postulación de su convocatoria
 * (FR-040, R-98), con la hora de la BD.
 *
 * Borra los sustentos y las constancias del almacenamiento; de cada versión deja solo las claves
 * sin datos personales del `contenido`, y quita bonificaciones e IP. Conserva filas, código,
 * versiones, fechas, huellas y sellos, así que la verificación pública sigue respondiendo. Es la
 * única excepción a la versión inmutable (FR-008) y por eso escribe con el constructor de
 * consultas.
 *
 * Como `municas:limpiar-sustentos`, corre en un contexto global declarado, con `tenant_id`
 * explícito por fila, y es repetible. Si un objeto no se puede borrar, la postulación queda para
 * la siguiente corrida.
 */
#[Signature('municas:suprimir-postulaciones')]
#[Description('Suprime los datos personales de las postulaciones de cuentas eliminadas que cumplieron su retención')]
class SuprimirPostulaciones extends Command
{
    /** Claves del `contenido` de una versión que no tienen datos personales. */
    private const array CLAVES_QUE_SE_CONSERVAN = ['esquema', 'postulacion', 'municipalidad', 'convocatoria', 'puesto'];

    private const string NOMBRE_DE_SUSTENTO = 'Documento eliminado';

    public function handle(RelojDeBaseDeDatos $reloj, AlmacenDeDocumentos $almacen, Auditor $auditor, MunicipalidadActual $municipalidadActual): int
    {
        $suprimidas = $municipalidadActual->sinAislamiento(function () use ($reloj, $almacen, $auditor): int {
            $limite = $reloj->ahora()->subYears((int) config('municas.postulaciones_retencion_anios'));
            $suprimidas = 0;

            $this->vencidas($limite)->chunkById(100, function (Collection $postulaciones) use ($limite, $reloj, $almacen, $auditor, &$suprimidas): void {
                foreach ($postulaciones as $postulacion) {
                    try {
                        $suprimidas += $this->suprimir($postulacion, $limite, $reloj, $almacen, $auditor);
                    } catch (Throwable $error) {
                        report($error);
                    }
                }
            });

            return $suprimidas;
        });

        $this->info($suprimidas === 1 ? 'Se suprimieron los datos de 1 postulación.' : "Se suprimieron los datos de {$suprimidas} postulaciones.");

        return self::SUCCESS;
    }

    /**
     * Enviadas (también las retiradas) de cuentas anonimizadas, sin suprimir y con el plazo
     * cumplido.
     *
     * @return Builder<Postulacion>
     */
    private function vencidas(CarbonImmutable $limite): Builder
    {
        return Postulacion::query()
            ->whereNull('datos_suprimidos_en')
            ->where('ultima_version', '>', 0)
            ->whereHas('postulante', fn (Builder $postulante) => $postulante->whereNotNull('anonimizado_en'))
            ->whereHas('convocatoria', fn (Builder $convocatoria) => $convocatoria->where('postulacion_cierre_en', '<=', $limite));
    }

    /**
     * @return int 1 si se suprimió; 0 si ya no correspondía
     */
    private function suprimir(Postulacion $candidata, CarbonImmutable $limite, RelojDeBaseDeDatos $reloj, AlmacenDeDocumentos $almacen, Auditor $auditor): int
    {
        return DB::transaction(function () use ($candidata, $limite, $reloj, $almacen, $auditor): int {
            $postulacion = $this->vencidas($limite)
                ->where('tenant_id', $candidata->tenant_id)
                ->whereKey($candidata->id)
                ->useWritePdo()
                ->lockForUpdate()
                ->first();

            if ($postulacion === null) {
                return 0;
            }

            $this->suprimirSustentos($postulacion, $reloj, $almacen);
            $this->suprimirVersiones($postulacion, $almacen);
            $this->suprimirResultadosYReclamos($postulacion);

            Postulacion::query()
                ->where('tenant_id', $postulacion->tenant_id)
                ->whereKey($postulacion->id)
                ->update([
                    'borrador' => json_encode(['respuestas' => (object) [], 'bonificaciones' => [], 'declaraciones' => []]),
                    'datos_suprimidos_en' => $reloj->expresionAhora(),
                ]);

            $auditor->registrar('postulacion.datos_suprimidos', $postulacion, ['codigo' => $postulacion->codigo], $postulacion->tenant_id, sinActor: true);

            return 1;
        });
    }

    private function suprimirSustentos(Postulacion $postulacion, RelojDeBaseDeDatos $reloj, AlmacenDeDocumentos $almacen): void
    {
        $sustentos = fn (): Builder => Sustento::query()
            ->where('tenant_id', $postulacion->tenant_id)
            ->where('postulacion_id', $postulacion->id);

        $sustentos()->whereNull('borrado_en')->useWritePdo()->get()
            ->each(fn (Sustento $sustento) => $almacen->borrar($sustento->clave));

        $sustentos()->whereNull('borrado_en')->update(['borrado_en' => $reloj->expresionAhora()]);
        // El nombre del archivo suele llevar el del postulante.
        $sustentos()->update(['nombre' => self::NOMBRE_DE_SUSTENTO]);
    }

    /**
     * Vacía lo que identifica o cuenta algo personal de la evaluación (R-114): los nombres y el
     * detalle de lo publicado, el texto y la respuesta de los reclamos y las observaciones de las
     * marcas. Conserva el código, el DNI parcial, los puntajes y la condición, porque el orden de
     * mérito publicado debe seguir siendo comprobable; las actas y los escaneos no se tocan. Los
     * `CHECK` de la BD exigen respuesta en un reclamo resuelto y observación en una marca que no
     * cumple, así que ahí queda la cadena vacía.
     */
    private function suprimirResultadosYReclamos(Postulacion $postulacion): void
    {
        ResultadoPublicado::query()
            ->where('tenant_id', $postulacion->tenant_id)
            ->where('postulacion_id', $postulacion->id)
            ->update(['nombres' => null, 'detalle' => null]);

        $reclamos = fn (): Builder => Reclamo::query()
            ->where('tenant_id', $postulacion->tenant_id)
            ->where('postulacion_id', $postulacion->id);

        $reclamos()->update(['texto' => null]);
        $reclamos()->where('estado', EstadoReclamo::Presentado)->update(['respuesta' => null]);
        $reclamos()->where('estado', '!=', EstadoReclamo::Presentado)->update(['respuesta' => '']);

        MarcaRequisito::query()
            ->where('tenant_id', $postulacion->tenant_id)
            ->whereIn('evaluacion_id', Evaluacion::query()->where('tenant_id', $postulacion->tenant_id)->where('postulacion_id', $postulacion->id)->select('id'))
            ->whereNotNull('observacion')
            ->update(['observacion' => '']);
    }

    private function suprimirVersiones(Postulacion $postulacion, AlmacenDeDocumentos $almacen): void
    {
        $versiones = VersionPostulacion::query()
            ->where('tenant_id', $postulacion->tenant_id)
            ->where('postulacion_id', $postulacion->id)
            ->useWritePdo()
            ->get();

        foreach ($versiones as $version) {
            if ($version->constancia_clave !== null) {
                $almacen->borrar($version->constancia_clave);
            }

            VersionPostulacion::query()
                ->where('tenant_id', $version->tenant_id)
                ->whereKey($version->id)
                ->update([
                    'contenido' => json_encode(Arr::only($version->contenido, self::CLAVES_QUE_SE_CONSERVAN), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                    'ip' => '',
                    'bonificacion_discapacidad' => false,
                    'bonificacion_ffaa' => false,
                    'constancia_clave' => null,
                    'constancia_generada_en' => null,
                    'constancia_bytes' => null,
                ]);
        }

        Aceptacion::query()
            ->where('tenant_id', $postulacion->tenant_id)
            ->whereIn('version_postulacion_id', $versiones->modelKeys())
            ->update(['ip' => '']);
    }
}
