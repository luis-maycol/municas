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
    // Dentro del plazo (11/12 08:00 a 12:00 de Lima).
    hora_servidor: '2026-12-11T14:00:00Z',
    etapas: [
        {
            etapa: 'curricular',
            etiqueta: 'Evaluación curricular',
            publicada: true,
            publicacion_id: 5,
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
            reclamo: null,
            reclamos_anteriores: [],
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
    const html = renderToStaticMarkup(
        <MisResultados {...PUBLICADA} hora_servidor="2026-12-11T17:00:00Z" />,
    );

    expect(html).toContain('ya no está abierto');
    expect(html).not.toContain('Puedes reclamar');
});

test('si el plazo aún no empieza dice cuándo abre y cierra, y no «ya no está abierto»', () => {
    const html = renderToStaticMarkup(
        <MisResultados {...PUBLICADA} hora_servidor="2026-12-10T20:00:00Z" />,
    );

    expect(html).toContain(
        'El plazo para reclamar abre el 11/12/2026 08:00 y cierra el 11/12/2026 11:59:59',
    );
    expect(html).not.toContain('ya no está abierto');
    expect(html).toContain('disabled');
});

test('con el plazo abierto muestra el formulario con el contador de 3 000 caracteres', () => {
    const html = renderToStaticMarkup(<MisResultados {...PUBLICADA} />);

    expect(html).toContain('Tu reclamo (obligatorio)');
    expect(html).toContain('3000 caracteres restantes');
    expect(html).toContain('maxLength="3000"');
    expect(html).toContain('Presentar reclamo');
});

test('con un reclamo presentado muestra su número, el estado y la respuesta, y no el formulario', () => {
    const [curricular, finales] = PUBLICADA.etapas;
    const html = renderToStaticMarkup(
        <MisResultados
            {...PUBLICADA}
            etapas={[
                curricular.publicada
                    ? {
                          ...curricular,
                          reclamo: {
                              id: 1,
                              numero: 'Reclamo N.° 000001',
                              texto: 'Pido revisar <b>mi</b> título.',
                              presentado_en: '2026-12-11T14:00:00Z',
                              estado: 'infundado',
                              estado_etiqueta: 'Infundado',
                              respuesta: 'La marca se mantiene.',
                              resuelto_en: '2026-12-12T14:00:00Z',
                          },
                      }
                    : curricular,
                finales,
            ]}
        />,
    );

    expect(html).toContain('Reclamo N.° 000001');
    expect(html).toContain('Estado: Infundado');
    expect(html).toContain('Respuesta: La marca se mantiene.');
    expect(html).toContain('&lt;b&gt;mi&lt;/b&gt;');
    expect(html).not.toContain('Presentar reclamo');
});

test('si el resultado no admite reclamo no hay formulario', () => {
    const [curricular, finales] = PUBLICADA.etapas;
    const html = renderToStaticMarkup(
        <MisResultados
            {...PUBLICADA}
            etapas={[
                curricular.publicada
                    ? { ...curricular, puede_reclamar: false }
                    : curricular,
                finales,
            ]}
        />,
    );

    expect(html).not.toContain('Presentar reclamo');
});

test('la etapa de finales sin requisitos ni bonificaciones no rompe y muestra los puntajes', () => {
    const [curricular] = PUBLICADA.etapas;
    const finales = {
        ...(curricular as Extract<
            PropsDeMisResultados['etapas'][number],
            { publicada: true }
        >),
        etapa: 'finales',
        etiqueta: 'Resultados finales',
        resultado: 'accesitario',
        resultado_etiqueta: 'Accesitario',
        publico: {
            curricular: 10000,
            entrevista: 8000,
            total: 9000,
            final: 9000,
        },
        detalle: { requisitos: [], bonificaciones: [] },
    };
    const html = renderToStaticMarkup(
        <MisResultados {...PUBLICADA} etapas={[curricular, finales]} />,
    );

    expect(html).toContain('Resultado: Accesitario');
    expect(html).toContain('Puntaje final: 90,00');
    expect(html).toContain('Entrevista personal: 80,00');
});

test('una lista de detalle vacía o ausente no rompe la página', () => {
    const [curricular] = PUBLICADA.etapas;
    const sinDetalle = {
        ...(curricular as Extract<
            PropsDeMisResultados['etapas'][number],
            { publicada: true }
        >),
        detalle: {} as never,
        publico: undefined as never,
    };

    expect(() =>
        renderToStaticMarkup(
            <MisResultados {...PUBLICADA} etapas={[sinDetalle]} />,
        ),
    ).not.toThrow();
});
