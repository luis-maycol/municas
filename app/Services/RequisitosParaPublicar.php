<?php

namespace App\Services;

use App\Enums\CargoComite;
use App\Enums\EstadoDocumento;
use App\Enums\GrupoRequisito;
use App\Enums\TipoDocumento;
use App\Enums\TipoEtapaEvaluacion;
use App\Models\ComiteMiembro;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\EtapaEvaluacion;
use App\Models\Puesto;
use App\Models\Requisito;
use Illuminate\Validation\ValidationException;

/**
 * Lo que una convocatoria necesita para publicarse (FR-019, FR-009), leído del Primary porque
 * decide estado (Regla 6). Devuelve la lista completa de faltantes en el orden del panel, para
 * que el rechazo los diga todos a la vez. La usan la publicación, la edición tras publicar
 * (que revierte si deja de cumplirse) y la pantalla del panel.
 */
class RequisitosParaPublicar
{
    public const string SIN_PUESTOS = 'Falta al menos un puesto con sus requisitos.';

    public const string CRONOGRAMA_INCOMPLETO = 'Falta completar el cronograma: todas las etapas son obligatorias para publicar.';

    public const string SIN_EVALUACION = 'Falta la configuración de la evaluación: peso y puntajes de la evaluación curricular y de la entrevista.';

    public const string COMITE_INCOMPLETO = 'Falta el comité de selección completo: presidente, secretario y vocal con su resolución.';

    public const string SIN_BASES = 'Faltan las bases en PDF verificadas.';

    public const string COMITE_DESACTIVADO = 'El comité tiene miembros con la cuenta desactivada: hay que reemplazarlos antes de publicar.';

    public function __construct(private readonly DiasHabiles $diasHabiles) {}

    /**
     * Faltantes de FR-019 y de la difusión mínima (FR-009). Una lista vacía significa que la
     * convocatoria está completa.
     *
     * @return list<string>
     */
    public function faltantes(Convocatoria $convocatoria): array
    {
        return [
            ...$this->faltantesDePuestos($convocatoria),
            ...$this->faltantesDelCronograma($convocatoria),
            ...$this->evaluacionValida($convocatoria) ? [] : [self::SIN_EVALUACION],
            ...$this->comiteCompleto($convocatoria) ? [] : [self::COMITE_INCOMPLETO],
            ...$this->basesVerificadas($convocatoria) ? [] : [self::SIN_BASES],
        ];
    }

    /**
     * Al publicar se exige además que el comité no tenga miembros desactivados (FR-013). Tras
     * publicar no se exige: el panel avisa y RRHH reemplaza al miembro (FR-014).
     *
     * @return list<string>
     */
    public function faltantesParaPublicar(Convocatoria $convocatoria): array
    {
        $faltantes = $this->faltantes($convocatoria);

        if ($this->comiteCompleto($convocatoria) && $this->comiteConDesactivados($convocatoria)) {
            $faltantes[] = self::COMITE_DESACTIVADO;
        }

        return $faltantes;
    }

    /**
     * Rechazo con un mensaje por faltante (`faltantes.0`, `faltantes.1`…): Inertia comparte un
     * mensaje por clave, así la página recibe la lista entera.
     *
     * @param  list<string>  $faltantes
     */
    public static function excepcion(array $faltantes): ValidationException
    {
        $mensajes = [];

        foreach ($faltantes as $indice => $faltante) {
            $mensajes["faltantes.{$indice}"] = $faltante;
        }

        return ValidationException::withMessages($mensajes);
    }

    /**
     * @return list<string>
     */
    private function faltantesDePuestos(Convocatoria $convocatoria): array
    {
        $puestos = Puesto::query()->useWritePdo()->where('convocatoria_id', $convocatoria->id)->orderBy('orden')->get(['id', 'cargo']);

        if ($puestos->isEmpty()) {
            return [self::SIN_PUESTOS];
        }

        $conFormacion = Requisito::query()
            ->useWritePdo()
            ->whereIn('puesto_id', $puestos->pluck('id'))
            ->where('grupo', GrupoRequisito::Formacion)
            ->distinct()
            ->pluck('puesto_id')
            ->all();

        return array_values($puestos
            ->reject(fn (Puesto $puesto): bool => in_array($puesto->id, $conFormacion, true))
            ->map(fn (Puesto $puesto): string => "El puesto «{$puesto->cargo}» no tiene ningún requisito de formación académica.")
            ->all());
    }

    /**
     * El orden lo garantizan los `CHECK` de `convocatorias`; aquí, que esté completo y que la
     * difusión dure lo mínimo.
     *
     * @return list<string>
     */
    private function faltantesDelCronograma(Convocatoria $convocatoria): array
    {
        foreach (Convocatoria::CRONOGRAMA as $columna) {
            if ($convocatoria->getAttribute($columna) === null) {
                return [self::CRONOGRAMA_INCOMPLETO];
            }
        }

        $inicio = $convocatoria->difusion_inicio_en;
        $fin = $convocatoria->difusion_fin_en;

        if ($inicio === null || $fin === null) {
            return [self::CRONOGRAMA_INCOMPLETO];
        }

        $dias = $this->diasHabiles->entre($inicio, $fin);
        $faltan = $this->diasHabiles->faltan($inicio, $fin);

        if ($faltan === 0) {
            return [];
        }

        $minimo = $this->diasHabiles->minimo();

        return ["La difusión en Talento Perú dura {$dias} días hábiles: faltan {$faltan} para los {$minimo} exigidos."];
    }

    private function evaluacionValida(Convocatoria $convocatoria): bool
    {
        $etapas = EtapaEvaluacion::query()->useWritePdo()->where('convocatoria_id', $convocatoria->id)->get();
        $tipos = $etapas->map(fn (EtapaEvaluacion $etapa): string => $etapa->tipo->value)->sort()->values()->all();

        return $tipos === [TipoEtapaEvaluacion::Curricular->value, TipoEtapaEvaluacion::Entrevista->value]
            && $etapas->sum('peso_porcentaje') === 100;
    }

    private function comiteCompleto(Convocatoria $convocatoria): bool
    {
        $cargos = ComiteMiembro::query()
            ->useWritePdo()
            ->where('convocatoria_id', $convocatoria->id)
            ->whereNull('reemplazado_en')
            ->whereIn('cargo', CargoComite::obligatorios())
            ->count();

        return $cargos === count(CargoComite::obligatorios());
    }

    private function comiteConDesactivados(Convocatoria $convocatoria): bool
    {
        return ComiteMiembro::query()
            ->useWritePdo()
            ->where('convocatoria_id', $convocatoria->id)
            ->whereNull('reemplazado_en')
            ->whereHas('usuario', fn ($usuario) => $usuario->whereNotNull('desactivado_en'))
            ->exists();
    }

    private function basesVerificadas(Convocatoria $convocatoria): bool
    {
        return DocumentoConvocatoria::query()
            ->useWritePdo()
            ->where('convocatoria_id', $convocatoria->id)
            ->where('tipo', TipoDocumento::Bases)
            ->where('estado', EstadoDocumento::Verificado)
            ->whereNull('reemplazado_en')
            ->exists();
    }
}
