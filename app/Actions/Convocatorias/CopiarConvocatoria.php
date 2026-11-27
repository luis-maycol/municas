<?php

namespace App\Actions\Convocatorias;

use App\Http\Requests\Rrhh\GuardarConvocatoriaRequest;
use App\Models\Convocatoria;
use App\Models\EtapaEvaluacion;
use App\Services\Auditor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Nueva convocatoria a partir de otra de la misma municipalidad (FR-028, R-76). En una
 * transacción crea un borrador con el código nuevo, el objeto, las bonificaciones y `origen_id`,
 * y copia los puestos, los requisitos (cada uno con identidad nueva) y las etapas de evaluación.
 * No copia fechas, comité, documentos, comunicados, prórrogas, estado ni la marca de
 * suspensión. El origen no cambia: no necesita la guarda de R-66. Se audita con el origen.
 */
class CopiarConvocatoria
{
    public function __construct(private readonly Auditor $auditor) {}

    /**
     * @throws ValidationException si el código ya existe en la municipalidad.
     */
    public function ejecutar(Convocatoria $origen, string $codigo): Convocatoria
    {
        try {
            return DB::transaction(function () use ($origen, $codigo): Convocatoria {
                $origen->loadMissing(['puestos.requisitos', 'etapasEvaluacion']);

                $copia = new Convocatoria([
                    'codigo' => $codigo,
                    'objeto' => $origen->objeto,
                    'bonificacion_discapacidad' => $origen->bonificacion_discapacidad,
                    'bonificacion_ffaa' => $origen->bonificacion_ffaa,
                ]);
                $copia->forceFill(['origen_id' => $origen->id])->save();

                foreach ($origen->puestos as $puesto) {
                    $nuevo = $copia->puestos()->create($puesto->only([
                        'cargo', 'unidad_organica', 'plazas', 'remuneracion_centimos', 'lugar_prestacion', 'duracion_contrato', 'orden',
                    ]));

                    foreach ($puesto->requisitos as $requisito) {
                        $nuevo->requisitos()->create($requisito->only(['grupo', 'descripcion', 'orden']));
                    }
                }

                $origen->etapasEvaluacion->each(fn (EtapaEvaluacion $etapa): EtapaEvaluacion => $copia->etapasEvaluacion()->create(
                    $etapa->only(['tipo', 'peso_porcentaje', 'puntaje_maximo', 'puntaje_minimo']),
                ));

                $this->auditor->registrar('convocatoria.copiada', $copia, [
                    'origen_id' => $origen->id,
                    'codigo' => $copia->codigo,
                ]);

                return $copia;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['codigo' => GuardarConvocatoriaRequest::CODIGO_REPETIDO]);
        }
    }
}
