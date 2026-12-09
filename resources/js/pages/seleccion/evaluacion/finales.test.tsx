import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import Finales from '@/pages/seleccion/evaluacion/finales';
import type { PropsDeLosFinales } from '@/types/evaluacion';

// R-116, FR-014, FR-017, FR-040: por puesto total, bonificaciones, final, orden y condición; los
// empates sin resolver, visibles y con su formulario de desempate (justificación obligatoria); el
// bloqueo con cuántas entrevistas faltan y «Concluir» con su motivo cuando está deshabilitado.

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    Head: () => null,
    setLayoutProps: () => undefined,
    usePage: () => ({
        props: { municipalidadSlug: 'huamanga', errors: {} },
    }),
}));

const BASE: PropsDeLosFinales = {
    convocatoria: {
        id: 9,
        codigo: 'CAS 006-2026',
        version: 4,
        estado_efectivo: 'en_evaluacion',
    },
    avance: { registradas: 3, total: 3 },
    pesos: { curricular: 40, entrevista: 60 },
    puestos: [
        {
            id: 3,
            cargo: 'Chofer',
            plazas: 1,
            desierto: false,
            resultados: [
                {
                    postulacion_id: 41,
                    codigo: 'ABCDE-12345',
                    nombres: 'Ana Quispe',
                    condicion: 'ganador',
                    condicion_etiqueta: 'Ganador',
                    orden_merito: 1,
                    curricular: 4900,
                    entrevista: 4500,
                    total: 9400,
                    bonificaciones: {},
                    final: 9400,
                    empatado: false,
                    justificacion_desempate: null,
                    reclamo_fundado: null,
                },
                {
                    postulacion_id: 42,
                    codigo: 'FGHIJ-67890',
                    nombres: 'Beto Rojas',
                    condicion: 'accesitario',
                    condicion_etiqueta: 'Accesitario',
                    orden_merito: 2,
                    curricular: 4900,
                    entrevista: 3100,
                    total: 7720,
                    bonificaciones: { discapacidad: 1158 },
                    final: 8878,
                    empatado: false,
                    justificacion_desempate: null,
                    reclamo_fundado: null,
                },
                {
                    postulacion_id: 43,
                    codigo: 'KLMNO-11111',
                    nombres: 'Carla Soto',
                    condicion: 'no_apto',
                    condicion_etiqueta: 'No apto',
                    orden_merito: null,
                    curricular: 4900,
                    entrevista: null,
                    total: null,
                    bonificaciones: {},
                    final: null,
                    empatado: false,
                    justificacion_desempate: null,
                    reclamo_fundado: null,
                },
            ],
        },
        {
            id: 4,
            cargo: 'Secretaria',
            plazas: 1,
            desierto: true,
            resultados: [],
        },
    ],
    empates: [],
    desierto: false,
    bloqueo: null,
    puede_desempatar: true,
    conclusion: { puede: true, motivo: null },
    es_rrhh: true,
};

test('muestra por puesto el total, las bonificaciones, el final, el orden y la condición', () => {
    const html = renderToStaticMarkup(<Finales {...BASE} />);

    expect(html).toContain('Resultados finales');
    expect(html).toContain('Chofer · 1 plaza');
    expect(html).toContain('Ana Quispe');
    expect(html).toContain('ABCDE-12345');
    expect(html).toContain('94,00');
    expect(html).toContain('77,20');
    expect(html).toContain('Persona con discapacidad +11,58');
    expect(html).toContain('88,78');
    expect(html).toContain('Ganador');
    expect(html).toContain('Accesitario');
    expect(html).toContain('No apto');
    expect(html).toContain('<th scope="col"');
    expect(html).toContain('Puesto desierto');
    expect(html).not.toContain('Empate sin resolver');
});

test('señala los empates sin resolver con el formulario de desempate y la justificación obligatoria', () => {
    const html = renderToStaticMarkup(
        <Finales
            {...BASE}
            empates={[
                {
                    puesto_id: 3,
                    cruza_limite: true,
                    postulaciones: [
                        { id: 41, codigo: 'ABCDE-12345' },
                        { id: 42, codigo: 'FGHIJ-67890' },
                    ],
                    reclamo_fundado: null,
                },
            ]}
        />,
    );

    expect(html).toContain('Empate sin resolver');
    expect(html).toContain('role="note"');
    expect(html).toContain('sin desempatar no se puede generar el acta');
    expect(html).toContain('Prioridad de ABCDE-12345');
    expect(html).toContain('Justificación del desempate');
    expect(html).toMatch(/<textarea[^>]*name="justificacion"[^>]*required/);
    expect(html).toContain('maxLength="1000"');
    expect(html).toContain('Guardar desempate');
    expect(html).not.toMatch(/<button[^>]*disabled=""[^>]*>Guardar desempate/);
});

test('quien no es del comité ve el empate, pero no puede guardarlo', () => {
    const html = renderToStaticMarkup(
        <Finales
            {...BASE}
            puede_desempatar={false}
            empates={[
                {
                    puesto_id: 3,
                    cruza_limite: false,
                    postulaciones: [
                        { id: 41, codigo: 'ABCDE-12345' },
                        { id: 42, codigo: 'FGHIJ-67890' },
                    ],
                    reclamo_fundado: null,
                },
            ]}
        />,
    );

    expect(html).toContain('Empate sin resolver');
    expect(html).toMatch(/<button[^>]*disabled=""[^>]*>Guardar desempate/);
    expect(html).toContain('Solo los miembros vigentes del comité desempatan');
});

test('con una entrevista sin registrar muestra el bloqueo con cuántas faltan y no lista resultados', () => {
    const bloqueo = 'Falta 1 postulación del puesto Chofer.';
    const html = renderToStaticMarkup(
        <Finales
            {...BASE}
            bloqueo={bloqueo}
            avance={{ registradas: 2, total: 3 }}
            puestos={BASE.puestos.map((puesto) => ({
                ...puesto,
                resultados: [],
                desierto: false,
            }))}
            conclusion={{ puede: false, motivo: 'Primero se publican.' }}
        />,
    );

    expect(html).toContain('Todavía no se calculan los finales');
    expect(html).toContain(bloqueo);
    expect(html).toContain('2 de 3 entrevistas registradas');
    expect(html).not.toContain('<table');
});

test('«Concluir» explica por qué está deshabilitado', () => {
    const motivo =
        'El plazo de reclamos de los resultados finales sigue abierto hasta las 11:59:59 del 10/12/2026.';
    const html = renderToStaticMarkup(
        <Finales {...BASE} conclusion={{ puede: false, motivo }} />,
    );

    expect(html).toMatch(
        /<button[^>]*disabled=""[^>]*>Concluir la convocatoria/,
    );
    expect(html).toContain(motivo);
    expect(html).toContain('aria-describedby');
});

test('«Concluir» queda habilitado cuando se puede y no aparece para quien no es RRHH', () => {
    const habilitado = renderToStaticMarkup(<Finales {...BASE} />);
    const delComite = renderToStaticMarkup(
        <Finales {...BASE} es_rrhh={false} />,
    );

    expect(habilitado).not.toMatch(
        /<button[^>]*disabled=""[^>]*>Concluir la convocatoria/,
    );
    expect(habilitado).toContain('Concluir la convocatoria');
    expect(delComite).not.toContain('Concluir la convocatoria');
});

test('avisa cuando ningún puesto tiene ganador', () => {
    const html = renderToStaticMarkup(<Finales {...BASE} desierto />);

    expect(html).toContain('Ningún puesto tiene ganador');
    expect(html).toContain('quedará desierta');
});

test('muestra la columna Curricular y los pesos de cada etapa (hallazgo 4)', () => {
    const html = renderToStaticMarkup(<Finales {...BASE} />);

    expect(html).toContain('Pesos: evaluación curricular 40 %');
    expect(html).toContain('entrevista personal 60 %');
    expect(html).toContain('Curricular (40 %)');
    expect(html).toContain('Entrevista (60 %)');
    expect(html).toContain('49,00');
});

test('avisa del reclamo fundado que permite corregir la postulación o el desempate', () => {
    const [primero, ...resto] = BASE.puestos[0].resultados;
    const html = renderToStaticMarkup(
        <Finales
            {...BASE}
            puestos={[
                {
                    ...BASE.puestos[0],
                    resultados: [
                        {
                            ...primero,
                            reclamo_fundado: {
                                id: 8,
                                numero: 'Reclamo N.° 000008',
                            },
                        },
                        ...resto,
                    ],
                },
                BASE.puestos[1],
            ]}
            empates={[
                {
                    puesto_id: 3,
                    cruza_limite: false,
                    postulaciones: [
                        { id: 41, codigo: 'ABCDE-12345' },
                        { id: 42, codigo: 'FGHIJ-67890' },
                    ],
                    reclamo_fundado: { id: 8, numero: 'Reclamo N.° 000008' },
                },
            ]}
        />,
    );

    expect(html).toContain('Reclamo N.° 000008');
    expect(html).toContain('se puede corregir esta evaluación');
    expect(html).toContain('se puede corregir este desempate');
});

test('la columna Condición dice «Corregido por el Reclamo …» cuando la evaluación ya se corrigió', () => {
    const [primero, ...resto] = BASE.puestos[0].resultados;
    const conReclamo = (corregido: boolean) =>
        renderToStaticMarkup(
            <Finales
                {...BASE}
                puestos={[
                    {
                        ...BASE.puestos[0],
                        resultados: [
                            {
                                ...primero,
                                reclamo_fundado: {
                                    id: 8,
                                    numero: 'Reclamo N.° 000008',
                                    corregido,
                                },
                            },
                            ...resto,
                        ],
                    },
                    BASE.puestos[1],
                ]}
            />,
        );

    expect(conReclamo(true)).toContain('Corregido por el Reclamo N.° 000008');
    expect(conReclamo(true)).not.toContain('se puede corregir esta evaluación');
    expect(conReclamo(false)).toContain('se puede corregir esta evaluación');
});
