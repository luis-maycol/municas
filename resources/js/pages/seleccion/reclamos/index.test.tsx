import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import Reclamos from '@/pages/seleccion/reclamos';
import type { PropsDeLosReclamos } from '@/types/evaluacion';

// T548 (FR-031, FR-033): reclamos por etapa y publicación, texto plano, respuesta obligatoria
// y solo el comité resuelve.

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    Head: () => null,
    setLayoutProps: () => undefined,
    usePage: () => ({
        props: { municipalidadSlug: 'huamanga', errors: {} },
    }),
}));

const BASE: PropsDeLosReclamos = {
    convocatoria: { id: 9, codigo: 'CAS 006-2026' },
    etapas: [
        {
            etapa: 'curricular',
            etiqueta: 'Evaluación curricular',
            publicaciones: [
                {
                    id: 5,
                    numero: 1,
                    publicada_en: '2026-12-10T15:00:00Z',
                    reclamos: [
                        {
                            id: 1,
                            numero: 'Reclamo N.° 000001',
                            postulacion_id: 41,
                            codigo: 'ABCDE-12345',
                            nombres: 'Ana Quispe',
                            texto: 'Mi título <script>alert(1)</script> es válido.',
                            presentado_en: '2026-12-11T14:00:00Z',
                            estado: 'presentado',
                            estado_etiqueta: 'Presentado',
                            respuesta: null,
                        },
                        {
                            id: 2,
                            numero: 'Reclamo N.° 000002',
                            postulacion_id: 42,
                            codigo: 'FGHIJ-67890',
                            nombres: 'Beto Rojas',
                            texto: 'Revisen mi experiencia.',
                            presentado_en: '2026-12-11T15:00:00Z',
                            estado: 'infundado',
                            estado_etiqueta: 'Infundado',
                            respuesta: 'La marca se mantiene.',
                        },
                    ],
                },
            ],
        },
    ],
    pendientes: 1,
    puede_resolver: true,
};

test('lista los reclamos por etapa y publicación con su estado y su respuesta', () => {
    const html = renderToStaticMarkup(<Reclamos {...BASE} />);

    expect(html).toContain('Evaluación curricular');
    expect(html).toContain('Publicación 1');
    expect(html).toContain('Reclamo N.° 000001');
    expect(html).toContain('Ana Quispe');
    expect(html).toContain('1 reclamo por resolver.');
    expect(html).toContain('Respuesta: La marca se mantiene.');
});

test('el texto del reclamo se escapa: nunca se interpreta como HTML', () => {
    const html = renderToStaticMarkup(<Reclamos {...BASE} />);

    expect(html).not.toContain('<script>');
    expect(html).toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
});

test('el comité ve el formulario solo en los pendientes, con la respuesta obligatoria', () => {
    const html = renderToStaticMarkup(<Reclamos {...BASE} />);

    expect(html.match(/Resolver reclamo/g)).toHaveLength(1);
    expect(html).toContain('Respuesta al postulante (obligatoria)');
    expect(html).toMatch(/<textarea[^>]*required/);
    expect(html).toContain('maxLength="3000"');
    expect(html).toContain('Fundado');
    expect(html).toContain('Infundado');
});

test('quien no es del comité consulta, pero no ve el formulario', () => {
    const html = renderToStaticMarkup(
        <Reclamos {...BASE} puede_resolver={false} />,
    );

    expect(html).not.toContain('Resolver reclamo');
    expect(html).toContain('Solo los miembros vigentes del comité');
});

test('enlaza a la evaluación de la postulación con una ruta de Wayfinder', () => {
    const html = renderToStaticMarkup(<Reclamos {...BASE} />);

    expect(html).toContain(
        'href="/huamanga/seleccion/convocatorias/9/evaluacion/curricular/41"',
    );
});

test('sin publicaciones dice que todavía no hay reclamos', () => {
    const html = renderToStaticMarkup(
        <Reclamos {...BASE} etapas={[]} pendientes={0} />,
    );

    expect(html).toContain('Todavía no se publicó ninguna etapa');
});

test('un reclamo fundado ofrece «Corregir evaluación» hacia la pantalla de su etapa; uno infundado, no', () => {
    const [curricular] = BASE.etapas;
    const fundado = {
        ...curricular.publicaciones[0].reclamos[0],
        estado: 'fundado' as const,
        estado_etiqueta: 'Fundado',
        respuesta: 'Corresponde corregir.',
    };
    const conEtapa = (etapa: string) =>
        renderToStaticMarkup(
            <Reclamos
                {...BASE}
                pendientes={0}
                etapas={[
                    {
                        ...curricular,
                        etapa,
                        publicaciones: [
                            {
                                ...curricular.publicaciones[0],
                                reclamos: [fundado],
                            },
                        ],
                    },
                ]}
            />,
        );

    expect(conEtapa('curricular')).toContain('Corregir evaluación');
    expect(conEtapa('curricular')).toContain(
        'href="/huamanga/seleccion/convocatorias/9/evaluacion/curricular/41"',
    );
    expect(conEtapa('entrevista')).toContain(
        'href="/huamanga/seleccion/convocatorias/9/evaluacion/entrevista"',
    );
    // Un reclamo sobre los finales se corrige en la entrevista (o en las bonificaciones).
    expect(conEtapa('finales')).toContain(
        'href="/huamanga/seleccion/convocatorias/9/evaluacion/entrevista"',
    );
    expect(renderToStaticMarkup(<Reclamos {...BASE} />)).not.toContain(
        'Corregir evaluación',
    );
});
