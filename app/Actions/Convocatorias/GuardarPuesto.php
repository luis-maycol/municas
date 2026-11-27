<?php

namespace App\Actions\Convocatorias;

use App\Models\Convocatoria;
use App\Models\Puesto;
use App\Models\Requisito;
use App\Services\Auditor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Agrega o edita un puesto con sus requisitos (FR-002, FR-003). Los requisitos con `id` se
 * conservan (identidad estable para la evaluación curricular de la 006), los nuevos se crean y
 * los ausentes se borran; el orden es el de la lista recibida.
 *
 * @phpstan-import-type DatosDePuesto from \App\Http\Requests\Rrhh\GuardarPuestoRequest
 * @phpstan-import-type RequisitoDelFormulario from \App\Http\Requests\Rrhh\GuardarPuestoRequest
 */
class GuardarPuesto
{
    /** Campos del puesto que se auditan con su valor (textos cortos y números). */
    private const array CAMPOS = ['cargo', 'unidad_organica', 'plazas', 'remuneracion_centimos', 'lugar_prestacion', 'duracion_contrato'];

    public const string REQUISITO_AJENO = 'Uno de los requisitos ya no pertenece a este puesto. Hay que recargar la página para ver los valores actuales.';

    public function __construct(
        private readonly Auditor $auditor,
        private readonly GuardaDeConvocatoria $guarda,
    ) {}

    /**
     * Sin `$puesto` crea uno nuevo al final de la lista.
     *
     * @param  DatosDePuesto  $datos
     * @param  list<RequisitoDelFormulario>  $requisitos
     *
     * @throws ValidationException
     */
    public function ejecutar(Convocatoria $convocatoria, ?Puesto $puesto, array $datos, array $requisitos, int $version, ?string $feDeErratas = null): Puesto
    {
        return DB::transaction(function () use ($convocatoria, $puesto, $datos, $requisitos, $version, $feDeErratas): Puesto {
            $comunicado = $this->guarda->paraEditar($convocatoria, $version, $feDeErratas, 'puestos');

            $antes = $puesto?->only(self::CAMPOS) ?? [];

            if ($puesto === null) {
                $orden = (int) Puesto::query()->where('convocatoria_id', $convocatoria->id)->max('orden') + 1;
                $puesto = $convocatoria->puestos()->create([...$datos, 'orden' => $orden]);
            } else {
                $puesto->fill($datos)->save();
            }

            $cambiosDeRequisitos = $this->sincronizarRequisitos($puesto, $requisitos);
            $despues = $puesto->only(self::CAMPOS);
            $cambiados = array_values(array_filter(self::CAMPOS, fn (string $campo): bool => ($antes[$campo] ?? null) !== $despues[$campo]));

            $this->auditor->registrar('convocatoria.editada', $convocatoria, [
                'seccion' => 'puestos',
                'operacion' => $antes === [] ? 'puesto_agregado' : 'puesto_editado',
                'puesto_id' => $puesto->id,
                'campos' => $cambiados,
                'antes' => array_intersect_key($antes, array_flip($cambiados)),
                'despues' => array_intersect_key($despues, array_flip($cambiados)),
                'requisitos' => $cambiosDeRequisitos,
                ...$comunicado ? ['fe_de_erratas_id' => $comunicado->id] : [],
            ]);

            $this->guarda->verificarQueSigaCompleta($convocatoria);

            return $puesto;
        });
    }

    /**
     * @param  list<RequisitoDelFormulario>  $requisitos
     * @return array{agregados: int, editados: list<int>, quitados: list<int>}
     *
     * @throws ValidationException si algún `id` no es de este puesto.
     */
    private function sincronizarRequisitos(Puesto $puesto, array $requisitos): array
    {
        $existentes = Requisito::query()->where('puesto_id', $puesto->id)->get()->keyBy('id');
        $conservados = array_values(array_filter(array_column($requisitos, 'id')));

        if (array_diff($conservados, $existentes->keys()->all()) !== []) {
            throw ValidationException::withMessages(['requisitos' => self::REQUISITO_AJENO]);
        }

        $quitados = array_values($existentes
            ->reject(fn (Requisito $requisito): bool => in_array($requisito->id, $conservados, true))
            ->map(fn (Requisito $requisito): int => $requisito->id)
            ->all());
        Requisito::query()->whereKey($quitados)->delete();

        $agregados = 0;
        $editados = [];

        foreach ($requisitos as $indice => $requisito) {
            $valores = ['grupo' => $requisito['grupo'], 'descripcion' => $requisito['descripcion'], 'orden' => $indice + 1];

            if ($requisito['id'] === null) {
                $puesto->requisitos()->create($valores);
                $agregados++;

                continue;
            }

            /** @var Requisito $existente */
            $existente = $existentes->get($requisito['id']);
            $existente->fill($valores);

            if ($existente->isDirty()) {
                $existente->save();
                $editados[] = $existente->id;
            }
        }

        return ['agregados' => $agregados, 'editados' => $editados, 'quitados' => $quitados];
    }
}
