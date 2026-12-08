import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import EvaluacionDeLaPostulacion from '@/pages/seleccion/evaluacion/postulacion';
import type { PropsDeLaEvaluacionDeUnaPostulacion } from '@/types/evaluacion';

// FR-005, FR-039: la pantalla guarda por postulación, navega entre las del puesto y avisa de la
// versión cambiada.

const ERROR_DE_VERSION =
    'Otro miembro del comité cambió esta evaluación. Recarga la página para ver la versión actual.';
let errores: Record<string, string> = {};

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    Head: () => null,
    setLayoutProps: () => undefined,
    usePage: () => ({ props: { municipalidadSlug: 'huamanga' } }),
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

test('avisa cuando otro miembro cambió la versión y ofrece recargar', () => {
    errores = { version: ERROR_DE_VERSION };
    const html = renderToStaticMarkup(
        <EvaluacionDeLaPostulacion {...POSTULACION} />,
    );

    expect(html).toContain(ERROR_DE_VERSION);
    expect(html).toContain('Recargar la página');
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
