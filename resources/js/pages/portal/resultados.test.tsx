import { readFileSync } from 'node:fs';
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import PortalResultados from '@/pages/portal/resultados';
import type { PropsDeResultadosPublicos } from '@/types/portal';

// FR-025, FR-028, FR-040: lista pública con DNI parcial, «noindex», «Actualizado el …», tabla
// legible, «Copiar enlace» y sin URL escritas a mano.

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    // `Head` real solo reparte sus hijos al <head>: aquí se dibujan para poder comprobarlos.
    Head: ({ children }: { children?: React.ReactNode }) => <>{children}</>,
}));

const PROPS: PropsDeResultadosPublicos = {
    municipalidad: {
        slug: 'carmen-alto',
        razon_social: 'Municipalidad Distrital de Carmen Alto',
        logo_url: null,
    },
    convocatoria: { id: 9, codigo: 'CAS N.° 004-2026-MDCA' },
    etapas: [
        {
            etapa: 'curricular',
            etiqueta: 'Evaluación curricular',
            numero: 2,
            publicada_en: '2026-12-10T15:00:00Z',
            actualizada_en: '2026-12-12T20:30:00Z',
            plazo_reclamos: {
                inicio: '2026-12-11T13:00:00Z',
                fin: '2026-12-11T17:00:00Z',
            },
        },
    ],
    etapa_actual: 'curricular',
    puestos: [
        {
            id: 3,
            cargo: 'Asistente administrativo',
            plazas: 1,
            total: 120,
            desierto: false,
        },
        { id: 4, cargo: 'Chofer', plazas: 2, total: 30, desierto: false },
    ],
    puesto_actual: 3,
    resultados: {
        data: [
            {
                codigo: 'ABCDE12345',
                nombres: 'Quispe Huamán, María',
                dni_parcial: '****8912',
                resultado: 'apta',
                resultado_etiqueta: 'Apto',
                publico: {},
                orden_merito: null,
            },
            {
                codigo: 'FGHJK67890',
                nombres: 'Ccahuana Rojas, Luis',
                dni_parcial: '****1234',
                resultado: 'no_apta',
                resultado_etiqueta: 'No apto',
                publico: {},
                orden_merito: null,
            },
        ],
        pagina: 2,
        ultima_pagina: 3,
        total: 120,
        por_pagina: 50,
    },
};

function pagina(props: PropsDeResultadosPublicos = PROPS): string {
    return renderToStaticMarkup(<PortalResultados {...props} />);
}

test('la página pide a los buscadores que no la indexen con la meta robots de <Head>', () => {
    expect(pagina()).toContain('name="robots" content="noindex, nofollow"');
});

test('muestra nombres, DNI parcial y «Apto» o «No apto» en una tabla con leyenda y encabezados', () => {
    const html = pagina();

    expect(html).toContain('<table');
    expect(html).toContain('<caption');
    expect(html).toContain('scope="col"');
    expect(html).toContain('Quispe Huamán, María');
    expect(html).toContain('****8912');
    expect(html).toContain('Apto');
    expect(html).toContain('No apto');
    expect(html).not.toMatch(/\d{8}/);
});

test('con una publicación nueva muestra «Actualizado el …» y la fecha original en hora de Lima', () => {
    const html = pagina();

    expect(html).toContain('Publicado el 10 de diciembre de 2026');
    expect(html).toContain('Actualizado el 12 de diciembre de 2026');
    expect(html).toContain('hasta las 11:59:59 del 11/12/2026');
});

test('sin una nueva publicación no dice «Actualizado»', () => {
    const [etapa] = PROPS.etapas;
    const html = pagina({
        ...PROPS,
        etapas: [{ ...etapa, numero: 1, actualizada_en: null }],
    });

    expect(html).not.toContain('Actualizado el');
});

test('tiene «Copiar enlace», la elección de puesto y la paginación con enlaces de Wayfinder', () => {
    const html = pagina();

    expect(html).toContain('Copiar enlace');
    expect(html).toContain('Chofer');
    expect(html).toContain('Página 2 de 3');
    expect(html).toContain(
        'href="/carmen-alto/convocatorias/9/resultados?etapa=curricular&amp;puesto=3&amp;page=1"',
    );
    expect(html).toContain(
        'href="/carmen-alto/convocatorias/9/resultados?etapa=curricular&amp;puesto=3&amp;page=3"',
    );
});

test('el código de la página no escribe rutas a mano: solo usa Wayfinder', () => {
    const fuente = readFileSync(
        'resources/js/pages/portal/resultados.tsx',
        'utf-8',
    );

    expect(fuente).toContain("from '@/routes/portal'");
    expect(fuente).not.toMatch(/(href|to)=["'`]\//);
    expect(fuente).not.toMatch(/['"`]\/[a-z-]+\/convocatorias/);
});

test('un portal sin puestos con resultados avisa en lugar de dibujar una tabla vacía', () => {
    const html = pagina({
        ...PROPS,
        puestos: [],
        puesto_actual: null,
        resultados: null,
    });

    expect(html).not.toContain('<table');
    expect(html).toContain('Todavía no hay resultados publicados');
});

test('en los finales muestra el orden de mérito, el puntaje total, las bonificaciones y el final', () => {
    const html = renderToStaticMarkup(
        <PortalResultados
            {...PROPS}
            etapas={[
                {
                    ...PROPS.etapas[0],
                    etapa: 'finales',
                    etiqueta: 'Resultados finales',
                    numero: 1,
                    actualizada_en: null,
                },
            ]}
            etapa_actual="finales"
            pesos={{ curricular: 40, entrevista: 60 }}
            puestos={[{ ...PROPS.puestos[0], desierto: true }]}
            resultados={{
                ...PROPS.resultados!,
                total: 1,
                data: [
                    {
                        codigo: 'ABCDE12345',
                        nombres: 'Quispe Huamán, María',
                        dni_parcial: '****5678',
                        resultado: 'ganador',
                        resultado_etiqueta: 'Ganador',
                        publico: {
                            curricular: 4900,
                            entrevista: 3100,
                            total: 7720,
                            bonificaciones: { discapacidad: 1158 },
                            final: 8878,
                        },
                        orden_merito: 1,
                    },
                ],
            }}
        />,
    );

    expect(html).toContain('Orden');
    // Hallazgo 4: columna Curricular y los pesos de cada etapa.
    expect(html).toContain('Curricular (40 %)');
    expect(html).toContain('Entrevista (60 %)');
    expect(html).toContain('Pesos del puntaje: evaluación curricular 40 %');
    expect(html).toContain('49,00');
    expect(html).toContain('31,00');
    expect(html).toContain('Puntaje total');
    expect(html).toContain('77,20');
    expect(html).toContain('Persona con discapacidad +11,58');
    expect(html).toContain('88,78');
    expect(html).toContain('Ganador');
    expect(html).toContain('Puesto desierto');
});
