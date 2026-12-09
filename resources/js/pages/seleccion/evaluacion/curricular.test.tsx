import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import ListaCurricular from '@/pages/seleccion/evaluacion/curricular';
import type { PropsDeLaListaCurricular } from '@/types/evaluacion';

// FR-002, FR-004, FR-008: lista con el avance, los filtros y el estado de cada postulación.

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    Head: () => null,
    setLayoutProps: () => undefined,
    usePage: () => ({ props: { municipalidadSlug: 'huamanga' } }),
}));

const LISTA: PropsDeLaListaCurricular = {
    convocatoria: {
        id: 9,
        codigo: 'CAS 006-2026',
        estado_efectivo: 'en_evaluacion',
    },
    puestos: [{ id: 3, cargo: 'Chofer' }],
    avance: { evaluadas: 12, total: 30 },
    postulaciones: {
        data: [
            {
                id: 41,
                codigo: 'ABCDE-12345',
                nombres: 'Ana Quispe',
                puesto: 'Chofer',
                estado_curricular: 'en_curso',
                estado_etiqueta: 'En curso',
                marcas_hechas: 1,
                marcas_total: 3,
                reclamo_fundado: null,
            },
        ],
        total: 1,
        current_page: 1,
        last_page: 1,
        prev_page_url: null,
        next_page_url: null,
    },
    filtros: { puesto: null, estado: null, buscar: '' },
};

test('la lista muestra el avance «12 de 30 evaluadas», los filtros y cada postulación con su estado', () => {
    const html = renderToStaticMarkup(<ListaCurricular {...LISTA} />);

    expect(html).toContain('12 de 30 evaluadas');
    expect(html).toContain('name="puesto"');
    expect(html).toContain('name="estado"');
    expect(html).toContain('name="buscar"');
    expect(html).toContain('ABCDE-12345');
    expect(html).toContain('Ana Quispe');
    expect(html).toContain('En curso');
    expect(html).toContain('1 de 3 requisitos marcados');
    expect(html).toContain(
        'href="/huamanga/seleccion/convocatorias/9/evaluacion/curricular/41"',
    );
});

test('avisa en la fila que un reclamo fundado permite corregir la evaluación', () => {
    const html = renderToStaticMarkup(
        <ListaCurricular
            {...LISTA}
            postulaciones={{
                ...LISTA.postulaciones,
                data: [
                    {
                        ...LISTA.postulaciones.data[0],
                        reclamo_fundado: {
                            id: 7,
                            numero: 'Reclamo N.° 000007',
                        },
                    },
                ],
            }}
        />,
    );

    expect(html).toContain('Reclamo N.° 000007 fundado');
    expect(html).toContain('se puede corregir esta evaluación');
});
