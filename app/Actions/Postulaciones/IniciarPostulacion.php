<?php

namespace App\Actions\Postulaciones;

use App\Enums\EstadoConvocatoria;
use App\Enums\EstadoMunicipalidad;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\Puesto;
use App\Services\RelojDeBaseDeDatos;
use App\Services\ResultadoDelEnvio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Inicia la postulación del postulante en la convocatoria eligiendo el puesto (FR-001, FR-006,
 * R-83). Si ya tiene una, la devuelve tal como está (sin cambiar el puesto: eso es una
 * corrección, FR-008a). Si no, comprueba en la BD que la convocatoria recibe postulaciones a la
 * hora de la BD (no es la decisión del plazo, que se toma al enviar, R-84) y crea el borrador con
 * `createOrFirst`: nunca se pregunta «¿existe?» antes de insertar, así dos pestañas terminan en la
 * misma fila por `UNIQUE (convocatoria_id, postulante_id)`.
 */
class IniciarPostulacion
{
    /** Reintentos si el código aleatorio choca con otro (improbable: unos 50 bits). */
    private const int INTENTOS_DE_CODIGO = 5;

    public function __construct(private readonly RelojDeBaseDeDatos $reloj) {}

    /**
     * @throws ValidationException si la convocatoria no recibe postulaciones (en `plazo`)
     */
    public function ejecutar(Convocatoria $convocatoria, Puesto $puesto, Postulante $postulante): Postulacion
    {
        $existente = Postulacion::delPostulanteEn($postulante, $convocatoria);

        if ($existente !== null) {
            return $existente;
        }

        if (! $this->recibePostulaciones($convocatoria)) {
            throw ValidationException::withMessages(['plazo' => $this->motivo($convocatoria)]);
        }

        for ($intento = 1; ; $intento++) {
            try {
                return DB::transaction(fn (): Postulacion => $convocatoria->postulaciones()->createOrFirst(
                    ['postulante_id' => $postulante->id],
                    ['puesto_id' => $puesto->id, 'codigo' => Postulacion::codigoNuevo()],
                ));
            } catch (UniqueConstraintViolationException $excepcion) {
                if ($intento >= self::INTENTOS_DE_CODIGO) {
                    throw $excepcion;
                }
            }
        }
    }

    /**
     * Publicada o en postulación, en [inicio, cierre) según la hora de la BD y con la
     * municipalidad activa, en una sola consulta del Primary.
     */
    private function recibePostulaciones(Convocatoria $convocatoria): bool
    {
        return Convocatoria::query()
            ->useWritePdo()
            ->whereKey($convocatoria->id)
            ->whereIn('estado', [EstadoConvocatoria::Publicada, EstadoConvocatoria::EnPostulacion])
            ->where('postulacion_inicio_en', '<=', $this->reloj->expresionAhora())
            ->where('postulacion_cierre_en', '>', $this->reloj->expresionAhora())
            ->whereHas('municipalidad', fn (Builder $municipalidad): Builder => $municipalidad->where('estado', EstadoMunicipalidad::Activa))
            ->exists();
    }

    private function motivo(Convocatoria $convocatoria): string
    {
        $releida = Convocatoria::query()->useWritePdo()->findOrFail($convocatoria->id);
        $municipalidad = Municipalidad::query()->useWritePdo()->findOrFail($releida->tenant_id);

        return (ResultadoDelEnvio::porDisponibilidad($releida, $municipalidad, $this->reloj->ahora()) ?? ResultadoDelEnvio::noRegistrado())->mensaje;
    }
}
