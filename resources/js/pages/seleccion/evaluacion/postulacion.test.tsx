import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import EvaluacionDeLaPostulacion from '@/pages/seleccion/evaluacion/postulacion';
import type { PropsDeLaEvaluacionDeUnaPostulacion } from '@/types/evaluacion';

// FR-005, FR-039: la pantalla guarda por postulación, navega entre las del puesto y avisa de la
// versión cambiada.

const ERROR_DE_VERSION =
    'Otro miembro del comité guardó cambios en esta evaluación mientras estaba abierta. Recargamos la ficha con lo último guardado; conviene revisarla y volver a marcar si hace falta.';
let errores: Record<string, string> = {};
// Errores de la página: sobreviven al remonte del formulario que provoca la recarga (FR-039).
let erroresDePagina: Record<string, string> = {};

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    Head: () => null,
    setLayoutProps: () => undefined,
    usePage: () => ({
        props: { municipalidadSlug: 'huamanga', errors: erroresDePagina },
    }),
    useForm: (datos: unknown) => ({
        data: datos,
        setData: () => undefined,
        errors: errores,
        processing: false,
        transform: () => undefined,
        submit: () => undefined,
    }),
}));

const POSTULACION: PropsDeLaEvaluacionDeUnaPostulacion = {
    convocatoria: { id: 9, codigo: 'CAS 006-2026' },
    postulacion: { id: 41, codigo: 'ABCDE-12345' },
    expediente: {
        numero: 1,
        enviada_en: '2026-12-15T04:59:58.000000Z',
        huella: 'a'.repeat(64),
        sello: 'sello',
        constancia_lista: true,
        puesto: 'Chofer',
        datos_suprimidos: false,
        identidad: {
            dni: '04567891',
            nombres: 'Ana Quispe',
            fecha_nacimiento: '1995-03-02',
        },
        requisitos: [
            {
                id: 1,
                grupo_etiqueta: 'Formación',
                texto: 'Licencia A-I',
                declaracion: 'Cuento con la licencia.',
                formaciones: [],
                experiencias: [],
                sustentos: [],
            },
            {
                id: 2,
                grupo_etiqueta: 'Experiencia',
                texto: 'Dos años manejando',
                declaracion: 'Trabajé como chofer.',
                formaciones: [],
                experiencias: [],
                sustentos: [],
            },
        ],
        bonificaciones: [],
    } as unknown as PropsDeLaEvaluacionDeUnaPostulacion['expediente'],
    evaluacion: null,
    bonificaciones_activas: [],
    reclamo_fundado: null,
    anterior: 40,
    siguiente: null,
    puede_evaluar: true,
};

test('la pantalla de evaluación guarda por postulación, una tarjeta por requisito, con Anterior y Siguiente', () => {
    errores = {};
    erroresDePagina = {};
    const html = renderToStaticMarkup(
        <EvaluacionDeLaPostulacion {...POSTULACION} />,
    );

    expect(html.match(/type="submit"/g)).toHaveLength(1);
    expect(html).toContain('Guardar');
    expect(html.match(/¿Cumple este requisito\?/g)).toHaveLength(2);
    expect(html).toContain(
        'href="/huamanga/seleccion/convocatorias/9/evaluacion/curricular/40"',
    );
    expect(html).toContain('Anterior');
    expect(html).toContain('Siguiente');
    expect(html).not.toContain(ERROR_DE_VERSION);
});

test('avisa de forma persistente cuando otro miembro guardó antes, aunque el formulario se haya rearmado', () => {
    // La recarga cambia la `key` del formulario: sus errores se pierden, los de la página no.
    errores = {};
    erroresDePagina = { version: ERROR_DE_VERSION };
    const html = renderToStaticMarkup(
        <EvaluacionDeLaPostulacion {...POSTULACION} />,
    );
    erroresDePagina = {};

    expect(html).toContain(ERROR_DE_VERSION);
    expect(html).toContain('La evaluación cambió mientras estaba abierta');
    expect(html).toContain('role="alert"');
});

test('sin permiso para evaluar no hay botón «Guardar» y se avisa que es solo lectura', () => {
    errores = {};
    const html = renderToStaticMarkup(
        <EvaluacionDeLaPostulacion {...POSTULACION} puede_evaluar={false} />,
    );

    expect(html).not.toContain('type="submit"');
    expect(html).toContain('Solo lectura');
});

test('sin nada que evaluar el botón «Guardar» queda inactivo y se explica', () => {
    errores = {};
    const vacia = {
        ...POSTULACION,
        expediente: { ...POSTULACION.expediente, requisitos: [] },
    };
    const html = renderToStaticMarkup(<EvaluacionDeLaPostulacion {...vacia} />);

    expect(html).toMatch(/<button[^>]*type="submit"[^>]*disabled/);
    expect(html).toContain('No hay requisitos ni bonificaciones que evaluar');
});
