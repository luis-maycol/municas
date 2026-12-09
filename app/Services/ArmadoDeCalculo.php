<?php

namespace App\Services;

use App\Enums\EstadoCurricular;
use App\Enums\EstadoEntrevista;
use App\Enums\EstadoPostulacion;
use App\Enums\TipoBonificacion;
use App\Enums\TipoEtapaEvaluacion;
use App\Models\Convocatoria;
use App\Models\EtapaEvaluacion;
use App\Models\Postulacion;

/**
 * Arma, desde la base de datos, lo que recibe `CalculadoraDeResultados` (R-102, R-103, FR-019):
 * la configuración de la convocatoria (pesos, máximos, mínimo de la entrevista, bonificaciones
 * activas y plazas por puesto) y una entrada por postulación enviada. Todo se lee del Primary.
 * `conPrioridades = false` ignora lo que el comité ya desempató, para saber qué postulaciones
 * están empatadas de verdad.
 */
class ArmadoDeCalculo
{
    public function __construct(private readonly CalculadoraDeResultados $calculadora) {}

    public function calcular(Convocatoria $convocatoria, bool $conPrioridades = true): ResultadosCalculados
    {
        return $this->calculadora->calcular(
            $this->configuracion($convocatoria),
            $this->entradas($convocatoria, $conPrioridades),
        );
    }

    public function configuracion(Convocatoria $convocatoria): ConfiguracionDeCalculo
    {
        $etapas = $convocatoria->etapasEvaluacion()->useWritePdo()->get()->keyBy(fn (EtapaEvaluacion $etapa): string => $etapa->tipo->value);
        $curricular = $etapas->get(TipoEtapaEvaluacion::Curricular->value);
        $entrevista = $etapas->get(TipoEtapaEvaluacion::Entrevista->value);
        abort_if($curricular === null || $entrevista === null, 404);

        $activas = TipoBonificacion::activasEn($convocatoria);

        return new ConfiguracionDeCalculo(
            pesoCurricular: (int) $curricular->peso_porcentaje,
            pesoEntrevista: (int) $entrevista->peso_porcentaje,
            maximoCurricular: PuntajesDeEntrevista::desdeDecimal((string) $curricular->puntaje_maximo),
            maximoEntrevista: PuntajesDeEntrevista::desdeDecimal((string) $entrevista->puntaje_maximo),
            minimoEntrevista: PuntajesDeEntrevista::desdeDecimal((string) $entrevista->puntaje_minimo),
            discapacidadActiva: in_array(TipoBonificacion::Discapacidad, $activas, true),
            ffaaActiva: in_array(TipoBonificacion::Ffaa, $activas, true),
            plazasPorPuesto: $convocatoria->puestos()->useWritePdo()->pluck('plazas', 'id')->map(fn (mixed $plazas): int => (int) $plazas)->all(),
        );
    }

    /**
     * @return list<EntradaDeCalculo>
     */
    public function entradas(Convocatoria $convocatoria, bool $conPrioridades = true): array
    {
        $postulaciones = Postulacion::query()
            ->where('convocatoria_id', $convocatoria->id)
            ->where('estado', EstadoPostulacion::Enviada)
            ->with('evaluacion')
            ->orderBy('id')
            ->useWritePdo()
            ->get();

        return array_values($postulaciones->map(function (Postulacion $postulacion) use ($conPrioridades): EntradaDeCalculo {
            $evaluacion = $postulacion->evaluacion;
            $registrada = $evaluacion !== null && in_array($evaluacion->estado_entrevista, [EstadoEntrevista::Aprobada, EstadoEntrevista::Desaprobada], true);

            return new EntradaDeCalculo(
                postulacionId: $postulacion->id,
                puestoId: (int) $postulacion->puesto_vigente_id,
                apta: $evaluacion !== null && $evaluacion->estado_curricular === EstadoCurricular::Apta,
                entrevista: $registrada
                    ? (int) $evaluacion->entrevista_experiencia + (int) $evaluacion->entrevista_conocimiento + (int) $evaluacion->entrevista_cultura + (int) $evaluacion->entrevista_razonamiento
                    : null,
                noSePresento: $evaluacion !== null && $evaluacion->estado_entrevista === EstadoEntrevista::NoSePresento,
                discapacidadAceptada: $evaluacion?->discapacidad_aceptada === true,
                ffaaAceptada: $evaluacion?->ffaa_aceptada === true,
                prioridadDesempate: $conPrioridades ? $evaluacion?->prioridad_desempate : null,
            );
        })->all());
    }
}
