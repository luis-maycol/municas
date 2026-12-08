import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import MisResultados from '@/pages/postulacion/resultados';
import type { PropsDeMisResultados } from '@/types/postulacion';

// FR-027, R-111: antes de publicar «En evaluación»; después, resultado, observaciones y plazo.

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    Head: () => null,
}));

const BASE: PropsDeMisResultados = {
    municipalidad: {
        slug: 'huamanga',
        razon_social: 'Municipalidad de Huamanga',
    },
    convocatoria: { id: 9, codigo: 'CAS 006-2026' },
    codigo: 'ABCDE-12345',
    etapas: [
        {
            etapa: 'curricular',
            etiqueta: 'Evaluación curricular',
            publicada: false,
        },
        { etapa: 'finales', etiqueta: 'Resultados finales', publicada: false },
    ],
    hora_servidor: '2026-12-10T15:00:00Z',
};

const PUBLICADA: PropsDeMisResultados = {
    ...BASE,
    etapas: [
        {
            etapa: 'curricular',
            etiqueta: 'Evaluación curricular',
            publicada: true,
            publicacion: {
                numero: 1,
                publicada_en: '2026-12-10T15:00:00Z',
                actualizada: false,
            },
            resultado: 'no_apta',
            resultado_etiqueta: 'No apto',
            publico: {},
            detalle: {
                requisitos: [
                    {
                        requisito_id: 1,
                        grupo: 'formacion',
                        texto: 'Título',
                        cumple: true,
                        observacion: null,
                    },
                    {
                        requisito_id: 2,
                        grupo: 'experiencia',
                        texto: 'Dos años',
                        cumple: false,
                        observacion: 'No acredita el requisito.',
                    },
                ],
                bonificaciones: [
                    {
                        tipo: 'discapacidad',
                        aceptada: false,
                        observacion: 'Falta el carné.',
                    },
                ],
            },
            plazo: {
                inicio: '2026-12-11T13:00:00Z',
                fin: '2026-12-11T17:00:00Z',
                abierto: true,
            },
            puede_reclamar: true,
        },
        { etapa: 'finales', etiqueta: 'Resultados finales', publicada: false },
    ],
};

test('antes de publicar cada etapa dice «En evaluación»', () => {
    const html = renderToStaticMarkup(<MisResultados {...BASE} />);

    expect(html.match(/En evaluación\./g)).toHaveLength(2);
    expect(html).not.toContain('Resultado:');
});

test('publicada la etapa muestra el resultado, la observación del requisito y la bonificación', () => {
    const html = renderToStaticMarkup(<MisResultados {...PUBLICADA} />);

    expect(html).toContain('Resultado: No apto');
    expect(html).toContain('No cumple');
    expect(html).toContain('Observación: No acredita el requisito.');
    expect(html).toContain('Discapacidad: No aceptada. Falta el carné.');
    expect(html).toContain('Publicado el 10 de diciembre de 2026');
});

test('con el plazo abierto avisa hasta qué hora de Lima puede reclamar', () => {
    const html = renderToStaticMarkup(<MisResultados {...PUBLICADA} />);

    expect(html).toContain('Puedes reclamar hasta las 11:59:59 del 11/12/2026');
});

test('con el plazo cerrado avisa que ya no está abierto', () => {
    const [curricular, finales] = PUBLICADA.etapas;
    const html = renderToStaticMarkup(
        <MisResultados
            {...PUBLICADA}
            etapas={[
                curricular.publicada
                    ? {
                          ...curricular,
                          plazo: { ...curricular.plazo, abierto: false },
                      }
                    : curricular,
                finales,
            ]}
        />,
    );

    expect(html).toContain('ya no está abierto');
    expect(html).not.toContain('Puedes reclamar');
});
