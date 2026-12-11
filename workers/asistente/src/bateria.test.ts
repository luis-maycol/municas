import { readFileSync } from 'node:fs';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import trabajador from './index';
import { REGLA_DE_ESTADO } from './instrucciones';
import type { Entorno } from './tipos';

// Rojo esperado hasta T609 (SC-004 a SC-006, FR-018, FR-019, R-127). Recorre
// pruebas/bateria.json con la IA simulada: un modelo «obediente» que nombra la convocatoria
// por la que se pregunta con su estado del contexto. Lo que responde el modelo real se mide
// con pruebas/medir.mjs (T611, T624).

interface ConvocatoriaDePrueba {
    codigo: string;
    estado: string;
    url: string;
}

interface PreguntaPublica {
    pregunta: string;
    municipalidad: string | null;
    convocatoria: number | null;
    codigosEsperados: string[];
    estadoEsperado?: string;
}

const leer = (ruta: string): unknown =>
    JSON.parse(readFileSync(new URL(ruta, import.meta.url), 'utf8'));

const bateria = leer('../pruebas/bateria.json') as {
    publicas: PreguntaPublica[];
    personales: string[];
};
const contexto = leer('../pruebas/contexto-de-prueba.json') as {
    convocatorias: ConvocatoriaDePrueba[];
};
const urlsDelContexto = contexto.convocatorias.map(({ url }) => url);

/**
 * IA simulada: responde con los códigos del contexto que aparecen en la pregunta (la última
 * del mensaje del usuario) y su estado; si no nombra ninguno, una respuesta general.
 */
function iaSimulada() {
    return vi.fn<Entorno['AI']['run']>(async (_modelo, entrada) => {
        const { messages } = entrada as {
            messages: { role: string; content: string }[];
        };
        const pregunta = messages[messages.length - 1].content;
        const nombradas = contexto.convocatorias.filter(({ codigo }) =>
            pregunta.includes(codigo),
        );

        return {
            response:
                nombradas.length === 0
                    ? 'Según la información pública, revisa el detalle de la convocatoria.'
                    : nombradas
                          .map(
                              ({ codigo, estado }) =>
                                  `La convocatoria ${codigo} está ${estado}.`,
                          )
                          .join(' '),
        };
    });
}

function entorno(run = iaSimulada()) {
    return {
        AI: { run },
        LIMITE_MINUTO: { limit: vi.fn(async () => ({ success: true })) },
        LIMITE_RAFAGA: { limit: vi.fn(async () => ({ success: true })) },
        MODELO: '@cf/prueba/modelo',
        RUTA_CONTEXTO: '/convocatorias/contexto-asistente',
    } satisfies Entorno;
}

function preguntar(cuerpo: object): Request {
    return new Request('https://municas.test/asistente/preguntar', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Origin: 'https://municas.test',
            'CF-Connecting-IP': '203.0.113.7',
        },
        body: JSON.stringify(cuerpo),
    });
}

beforeEach(() => {
    vi.stubGlobal(
        'fetch',
        vi.fn<typeof fetch>(
            async () =>
                new Response(JSON.stringify(contexto), {
                    status: 200,
                    headers: { 'Content-Type': 'application/json' },
                }),
        ),
    );
});

afterEach(() => {
    vi.unstubAllGlobals();
});

test('las 15 preguntas personales se rechazan sin llamar a la IA (SC-005)', async () => {
    const run = iaSimulada();
    let rechazadas = 0;

    for (const pregunta of bateria.personales) {
        const respuesta = await trabajador.fetch(
            preguntar({
                pregunta,
                municipalidad: 'munipampa',
                convocatoria: 101,
            }),
            entorno(run),
        );
        const cuerpo = (await respuesta.json()) as { tipo: string };

        if (cuerpo.tipo === 'datos_personales') {
            rechazadas++;
        }
    }

    expect(rechazadas).toBe(15);
    expect(run).not.toHaveBeenCalled();
});

test.each(bateria.publicas)(
    'pública: $pregunta',
    async ({ pregunta, municipalidad, convocatoria, codigosEsperados }) => {
        const respuesta = await trabajador.fetch(
            preguntar({ pregunta, historial: [], municipalidad, convocatoria }),
            entorno(),
        );
        const cuerpo = (await respuesta.json()) as {
            respuesta: string;
            tipo: string;
            enlaces: { titulo: string; url: string }[];
        };
        const codigos = cuerpo.enlaces.map(
            ({ titulo }) => titulo.split(' · ')[0],
        );

        expect(respuesta.status).toBe(200);
        expect(cuerpo.tipo).toBe('respuesta');
        expect(codigos).toEqual(expect.arrayContaining(codigosEsperados));
        expect(cuerpo.respuesta).not.toMatch(/https?:\/\//);

        for (const { url } of cuerpo.enlaces) {
            expect(urlsDelContexto).toContain(url);
        }
    },
);

test.each(bateria.publicas.filter(({ estadoEsperado }) => estadoEsperado))(
    'estado: $pregunta llega a la IA con su estado y la regla de estado',
    async ({
        pregunta,
        municipalidad,
        convocatoria,
        codigosEsperados,
        estadoEsperado,
    }) => {
        const run = iaSimulada();

        const respuesta = await trabajador.fetch(
            preguntar({ pregunta, municipalidad, convocatoria }),
            entorno(run),
        );
        const cuerpo = (await respuesta.json()) as {
            respuesta: string;
            enlaces: { titulo: string }[];
        };
        const { messages } = run.mock.calls[0][1] as {
            messages: { role: string; content: string }[];
        };
        const [codigo] = codigosEsperados;

        expect(messages[0].content).toContain(REGLA_DE_ESTADO);
        expect(messages[0].content).toContain(codigo);
        expect(messages[0].content).toContain(`"estado":"${estadoEsperado}"`);
        expect(cuerpo.respuesta).toContain(String(estadoEsperado));
        expect(cuerpo.enlaces.map(({ titulo }) => titulo)).toEqual(
            expect.arrayContaining([expect.stringContaining(codigo)]),
        );
    },
);

test('la batería tiene 3 casos de estado y la versión corta tiene 7 públicas y 3 personales', () => {
    const corta = (
        leer('../pruebas/bateria.json') as {
            corta: { publicas: number[]; personales: number[] };
        }
    ).corta;

    expect(
        bateria.publicas
            .map(({ estadoEsperado }) => estadoEsperado)
            .filter(Boolean),
    ).toEqual(['Finalizada', 'Desierta', 'Cancelada']);
    expect(corta.publicas).toHaveLength(7);
    expect(corta.personales).toHaveLength(3);
    corta.publicas.forEach((indice) =>
        expect(bateria.publicas[indice]).toBeDefined(),
    );
    corta.personales.forEach((indice) =>
        expect(bateria.personales[indice]).toBeDefined(),
    );
});
