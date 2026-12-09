<?php

namespace App\Http\Controllers;

use App\Enums\EstadoConvocatoria;
use App\Models\User;
use App\Services\CatalogoDeConvocatorias;
use App\Services\PostulacionesDelPostulante;
use App\Services\RelojDeBaseDeDatos;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Portal público de convocatorias (FR-029 a FR-033, contracts/rutas-http.md). Sin sesión
 * obligatoria y sin municipalidad actual: los datos salen de CatalogoDeConvocatorias, el único
 * lector público entre municipalidades (ADR-09). El estado y la cuenta regresiva usan la hora
 * de la BD, que viaja como `hora_servidor` (R-64, R-71).
 */
class PortalController extends Controller
{
    public function index(Request $request, CatalogoDeConvocatorias $catalogo, RelojDeBaseDeDatos $reloj): Response
    {
        $ahora = $reloj->ahora();
        $filtros = $this->filtros($request);

        return Inertia::render('portal/index', [
            'convocatorias' => $catalogo->listar($filtros, $ahora, max(1, $request->integer('page', 1))),
            'filtros' => $filtros,
            'opciones' => $catalogo->opciones(),
            'hora_servidor' => $this->horaServidor($ahora),
            'asistente' => $this->asistente(),
        ]);
    }

    /**
     * Página pública de una municipalidad (`/{slug}`, FR-033, ADR-01): su razón social, logo y
     * provincia, y sus convocatorias con los mismos filtros del portal salvo el de municipalidad.
     * Un identificador inexistente responde 404.
     */
    public function municipalidad(Request $request, string $municipalidad, CatalogoDeConvocatorias $catalogo, RelojDeBaseDeDatos $reloj): Response
    {
        $datos = $catalogo->municipalidad($municipalidad);

        abort_if($datos === null, 404);

        $ahora = $reloj->ahora();
        $filtros = [...$this->filtros($request), 'municipalidad' => null];

        return Inertia::render('portal/municipalidad', [
            'municipalidad' => $datos,
            'convocatorias' => $catalogo->listar($filtros, $ahora, max(1, $request->integer('page', 1)), $municipalidad),
            'filtros' => $filtros,
            'opciones' => $catalogo->opciones($municipalidad),
            'hora_servidor' => $this->horaServidor($ahora),
            'asistente' => $this->asistente($municipalidad),
        ]);
    }

    /**
     * Un borrador, una convocatoria de otra municipalidad o un ID inexistente: el mismo 404.
     * `mi_postulacion` (feature 005, R-93) se lee fuera de la caché del catálogo y solo con un
     * postulante en sesión, para mostrar «Ver mi postulación» en lugar de «Postular».
     */
    public function show(Request $request, string $municipalidad, string $convocatoria, CatalogoDeConvocatorias $catalogo, RelojDeBaseDeDatos $reloj, PostulacionesDelPostulante $postulaciones): Response
    {
        $ahora = $reloj->ahora();
        $detalle = $catalogo->detalle($municipalidad, (int) $convocatoria, $ahora);

        abort_if($detalle === null, 404);

        $usuario = $request->user();
        $postulante = $usuario instanceof User && $usuario->esPostulante() ? $usuario->postulante : null;
        $estado = $postulante === null ? null : $postulaciones->estadoEn($detalle['id'], $postulante);

        return Inertia::render('portal/convocatoria', [
            'convocatoria' => $detalle,
            'mi_postulacion' => $estado === null ? null : ['estado' => $estado->value],
            'hora_servidor' => $this->horaServidor($ahora),
            'asistente' => $this->asistente($municipalidad, $detalle['id']),
        ]);
    }

    /**
     * Prop del asistente virtual (feature 007, FR-015, R-128): solo estas tres páginas la
     * reciben. Con `MUNICAS_ASISTENTE_URL` vacía la URL es nula y el portal no muestra el botón.
     * La municipalidad y la convocatoria de la página filtran el contexto que lee el Worker.
     *
     * @return array{url: string|null, municipalidad: string|null, convocatoria: int|null}
     */
    private function asistente(?string $municipalidad = null, ?int $convocatoria = null): array
    {
        $url = config('municas.asistente_url');

        return [
            'url' => is_string($url) && $url !== '' ? $url : null,
            'municipalidad' => $municipalidad,
            'convocatoria' => $convocatoria,
        ];
    }

    /**
     * Filtros de la consulta (FR-030). Un valor que no tiene el formato se ignora, como si no
     * se hubiera enviado: el portal es público y no responde con errores de validación.
     *
     * @return array{municipalidad: string|null, provincia: string|null, estado: string|null, cargo: string|null}
     */
    private function filtros(Request $request): array
    {
        $texto = fn (string $campo): string => trim($request->string($campo)->toString());

        $municipalidad = $texto('municipalidad');
        $provincia = $texto('provincia');
        $estado = EstadoConvocatoria::tryFrom($texto('estado'));
        $cargo = mb_substr($texto('cargo'), 0, 100);

        return [
            'municipalidad' => preg_match('/^[a-z0-9-]{3,40}$/', $municipalidad) === 1 ? $municipalidad : null,
            'provincia' => preg_match('/^\d{4}$/', $provincia) === 1 ? $provincia : null,
            'estado' => $estado === null || $estado === EstadoConvocatoria::Borrador ? null : $estado->value,
            'cargo' => $cargo === '' ? null : $cargo,
        ];
    }

    /**
     * UTC ISO 8601 con milisegundos, la base de la cuenta regresiva (R-71).
     */
    private function horaServidor(CarbonImmutable $ahora): string
    {
        return $ahora->utc()->format('Y-m-d\TH:i:s.v\Z');
    }
}
