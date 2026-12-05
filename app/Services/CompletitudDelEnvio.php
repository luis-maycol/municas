<?php

namespace App\Services;

use App\Enums\EstadoSustento;
use App\Enums\GrupoRequisito;
use App\Enums\TipoAceptacion;
use App\Enums\TipoDocumento;
use App\Models\DocumentoConvocatoria;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\Requisito;
use App\Models\Sustento;
use App\Models\TextoLegal;
use Illuminate\Validation\ValidationException;

/**
 * Lo que el envío exige del borrador antes de la sentencia del plazo (FR-012, FR-015, FR-018 a
 * FR-020), con los mismos mensajes que «Revisión» en el asistente:
 *
 * - la identidad del postulante completa y un puesto de la convocatoria;
 * - una declaración en cada requisito del puesto;
 * - al menos un sustento subido o verificado en formación, experiencia general, experiencia
 *   específica y cursos (en conocimientos el sustento es opcional);
 * - al menos un sustento subido o verificado en cada bonificación declarada (FR-018);
 * - ningún sustento vinculado subiendo (`pendiente`) ni rechazado. Uno `subido` cuya
 *   verificación todavía no termina no bloquea el envío (R-87).
 *
 * Las aceptaciones (FR-019, FR-020, R-89) se comparan aparte con `aceptaciones()`: lo que manda el
 * navegador al enviar debe cubrir cada declaración vigente con la huella vigente.
 */
class CompletitudDelEnvio
{
    /** Estados de un sustento que cuentan para su requisito. */
    private const array ESTADOS_VALIDOS = [EstadoSustento::Subido, EstadoSustento::Verificado];

    public const string DECLARACION_CAMBIADA = 'Una declaración cambió; vuelve a leerla.';

    public const string DOCUMENTO_AJENO = 'Aceptaste un documento que no es de esta convocatoria.';

    public function __construct(private readonly TextosLegalesVigentes $textos) {}

    /**
     * Mensajes de lo que falta, en el orden del asistente; vacío si está completo.
     *
     * @return list<string>
     */
    public function faltantes(Postulacion $postulacion, Postulante $postulante): array
    {
        $postulacion->loadMissing('puesto');
        $faltantes = [];

        if (blank($postulante->dni) || blank($postulante->nombres)) {
            $faltantes[] = 'Completa tu DNI y tus nombres en tu perfil.';
        }

        // La FK garantiza que el puesto existe; que sea de esta convocatoria lo comprueba aquí.
        if ($postulacion->puesto->convocatoria_id !== $postulacion->convocatoria_id) {
            return [...$faltantes, 'Elige un puesto de esta convocatoria.'];
        }

        $sustentos = $postulacion->sustentosDelExpediente();

        foreach ($postulacion->puesto->requisitos()->orderBy('orden')->orderBy('id')->get() as $requisito) {
            $declaracion = (string) data_get($postulacion->borrador, "respuestas.{$requisito->id}.declaracion", '');

            if (trim($declaracion) === '') {
                $faltantes[] = "Escribe tu declaración para «{$requisito->descripcion}».";
            }

            if ($this->exigeSustento($requisito) && ! $sustentos->contains(fn (Sustento $sustento): bool => $sustento->requisito_id === $requisito->id && in_array($sustento->estado, self::ESTADOS_VALIDOS, true))) {
                $faltantes[] = "Adjunta al menos un sustento en PDF para «{$requisito->descripcion}».";
            }
        }

        foreach ($postulacion->bonificacionesDeclaradas() as $bonificacion) {
            if (! $sustentos->contains(fn (Sustento $sustento): bool => $sustento->bonificacion === $bonificacion && in_array($sustento->estado, self::ESTADOS_VALIDOS, true))) {
                $faltantes[] = "Adjunta el sustento en PDF de la bonificación «{$bonificacion->etiqueta()}».";
            }
        }

        foreach ($sustentos as $sustento) {
            $faltantes[] = match ($sustento->estado) {
                EstadoSustento::Rechazado => "Reemplaza o quita «{$sustento->nombre}»: fue rechazado.",
                EstadoSustento::Pendiente => "Espera a que termine de subir «{$sustento->nombre}».",
                default => null,
            };
        }

        return array_values(array_filter($faltantes));
    }

    /**
     * @throws ValidationException con lo que falta en `completitud`
     */
    public function validar(Postulacion $postulacion, Postulante $postulante): void
    {
        $faltantes = $this->faltantes($postulacion, $postulante);

        if ($faltantes !== []) {
            throw ValidationException::withMessages(['completitud' => $faltantes]);
        }
    }

    /**
     * Lo que el postulante debe aceptar uno por uno (FR-019, FR-020): las cuatro declaraciones de
     * ley vigentes, cada formato verificado de la convocatoria y el consentimiento, con la huella
     * de lo que se le muestra. Van en el orden de `contenido.aceptaciones`: por tipo y referencia.
     *
     * @return list<DeclaracionRequerida>
     */
    public function declaracionesRequeridas(Postulacion $postulacion): array
    {
        $postulacion->loadMissing(['municipalidad', 'convocatoria']);

        $requeridas = [
            ...array_map(DeclaracionRequerida::deTexto(...), $this->textos->vigentes($postulacion->municipalidad)),
            ...$postulacion->convocatoria->formatosVigentes()->get()
                ->map(fn (DocumentoConvocatoria $formato): DeclaracionRequerida => new DeclaracionRequerida(
                    tipo: TipoAceptacion::FormatoConvocatoria,
                    referencia: $formato->id,
                    sha256: (string) $formato->sha256,
                    titulo: $formato->nombre,
                ))->all(),
        ];

        $tipos = array_map(fn (TipoAceptacion $tipo): string => $tipo->value, TipoAceptacion::cases());
        usort($requeridas, fn (DeclaracionRequerida $una, DeclaracionRequerida $otra): int => [array_search($una->tipo->value, $tipos, true), $una->referencia]
            <=> [array_search($otra->tipo->value, $tipos, true), $otra->referencia]);

        return $requeridas;
    }

    /**
     * Compara lo aceptado con lo vigente (FR-019 a FR-022, R-89) y devuelve lo que se registra.
     * Una referencia a otra versión de un texto o a un formato reemplazado, o una huella distinta,
     * significa que la declaración cambió mientras el postulante la leía; un documento que no es
     * de la convocatoria se rechaza; y falta cualquier declaración vigente sin aceptar.
     *
     * @param  list<AceptacionDeclarada>  $aceptadas
     * @return list<DeclaracionRequerida>
     *
     * @throws ValidationException con los mensajes en `aceptaciones`
     */
    public function aceptaciones(Postulacion $postulacion, array $aceptadas): array
    {
        $requeridas = $this->declaracionesRequeridas($postulacion);
        $cambiada = false;
        $ajena = false;

        foreach ($aceptadas as $aceptada) {
            $requerida = $this->buscar($requeridas, $aceptada);

            if ($requerida === null && $this->deOtraVersion($postulacion, $aceptada)) {
                $cambiada = true;
            } elseif ($requerida === null) {
                $ajena = true;
            } elseif ($requerida->sha256 !== $aceptada->sha256) {
                $cambiada = true;
            }
        }

        $mensajes = array_values(array_filter([
            $cambiada ? self::DECLARACION_CAMBIADA : null,
            $ajena ? self::DOCUMENTO_AJENO : null,
        ]));

        foreach ($requeridas as $requerida) {
            $aceptada = collect($aceptadas)->contains(fn (AceptacionDeclarada $aceptada): bool => $requerida->mismaQue($aceptada) && $requerida->sha256 === $aceptada->sha256);

            if (! $aceptada) {
                $mensajes[] = $requerida->faltante();
            }
        }

        if ($mensajes !== []) {
            throw ValidationException::withMessages(['aceptaciones' => $mensajes]);
        }

        return $requeridas;
    }

    /**
     * @param  list<DeclaracionRequerida>  $requeridas
     */
    public function buscar(array $requeridas, AceptacionDeclarada $aceptada): ?DeclaracionRequerida
    {
        return collect($requeridas)->first(fn (DeclaracionRequerida $requerida): bool => $requerida->mismaQue($aceptada));
    }

    /**
     * La referencia es otra versión de un texto legal del mismo tipo, o un formato de esta
     * convocatoria que ya no está vigente (reemplazado).
     */
    private function deOtraVersion(Postulacion $postulacion, AceptacionDeclarada $aceptada): bool
    {
        if ($aceptada->tipo === TipoAceptacion::FormatoConvocatoria) {
            return $postulacion->convocatoria->documentos()
                ->whereKey($aceptada->referencia)
                ->where('tipo', TipoDocumento::FormatoDeclaracion)
                ->exists();
        }

        $texto = TextoLegal::query()->find($aceptada->referencia);

        return $texto !== null && DeclaracionRequerida::tipoDe($texto->clave) === $aceptada->tipo;
    }

    private function exigeSustento(Requisito $requisito): bool
    {
        return $requisito->grupo !== GrupoRequisito::Conocimientos;
    }
}
