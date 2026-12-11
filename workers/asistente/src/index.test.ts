import { readFileSync } from 'node:fs';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import trabajador from './index';
import { REGLA_DE_ESTADO, REGLA_DE_FORMATO } from './instrucciones';
import type { Entorno } from './tipos';

// Rojo esperado hasta T609: workers/asistente/src/index.ts con contexto.ts, instrucciones.ts y
// enlaces.ts (T608) (FR-017 a FR-019, FR-023 a FR-025, FR-029, FR-030, contracts/asistente §2).

const ORIGEN = 'https://municas.test';

const contexto = JSON.parse(
    readFileSync(
        new URL('../pruebas/contexto-de-prueba.json', import.meta.url),
        'utf8',
    ),
) as { convocatorias: { codigo: string; url: string }[] };

type RunFalso = ReturnType<typeof vi.fn<Entorno['AI']['run']>>;

let fetchFalso: ReturnType<typeof vi.fn<typeof fetch>>;

function crearEntorno(
    run: RunFalso = vi.fn<Entorno['AI']['run']>(async () => ({
        response: 'Puedes postular hasta el 12/12/2026 23:59 en CAS-001-2026.',
    })),
    limites: { minuto?: boolean; rafaga?: boolean } = {},
) {
    return {
        AI: { run },
        LIMITE_MINUTO: {
            limit: vi.fn(async () => ({ success: limites.minuto ?? true })),
        },
        LIMITE_RAFAGA: {
            limit: vi.fn(async () => ({ success: limites.rafaga ?? true })),
        },
        MODELO: '@cf/prueba/modelo',
        RUTA_CONTEXTO: '/convocatorias/contexto-asistente',
    } satisfies Entorno;
}

function crearPeticion(
    cuerpo: unknown = {
        pregunta: '¿Hasta cuándo puedo postular?',
        historial: [],
        municipalidad: 'munipampa',
        convocatoria: 101,
    },
    opciones: {
        origen?: string | null;
        metodo?: string;
        ruta?: string;
    } = {},
): Request {
    const cabeceras = new Headers({
        'Content-Type': 'application/json',
        'CF-Connecting-IP': '203.0.113.7',
    });
    const origen = opciones.origen === undefined ? ORIGEN : opciones.origen;

    if (origen !== null) {
        cabeceras.set('Origin', origen);
    }

    const metodo = opciones.metodo ?? 'POST';

    return new Request(`${ORIGEN}${opciones.ruta ?? '/asistente/preguntar'}`, {
        method: metodo,
        headers: cabeceras,
        body:
            metodo === 'POST' || metodo === 'PUT'
                ? typeof cuerpo === 'string'
                    ? cuerpo
                    : JSON.stringify(cuerpo)
                : undefined,
    });
}

async function cuerpoDe(respuesta: Response): Promise<Record<string, unknown>> {
    return (await respuesta.json()) as Record<string, unknown>;
}

const MENSAJE_NO_DISPONIBLE =
    'El asistente no está disponible en este momento. Revisa la convocatoria o vuelve a intentarlo más tarde.';

beforeEach(() => {
    fetchFalso = vi.fn<typeof fetch>(
        async () =>
            new Response(JSON.stringify(contexto), {
                status: 200,
                headers: { 'Content-Type': 'application/json' },
            }),
    );
    vi.stubGlobal('fetch', fetchFalso);
});

afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

test('un Origin ajeno o ausente responde 403 sin consultar los límites', async () => {
    const entorno = crearEntorno();

    for (const origen of ['https://ejemplo.com', null]) {
        const respuesta = await trabajador.fetch(
            crearPeticion(undefined, { origen }),
            entorno,
        );

        expect(respuesta.status).toBe(403);
        expect(await cuerpoDe(respuesta)).toEqual({ error: 'origen' });
    }

    expect(entorno.LIMITE_MINUTO.limit).not.toHaveBeenCalled();
});

test('GET u otra ruta responden 404 y OPTIONS responde 204 sin cabeceras CORS', async () => {
    const entorno = crearEntorno();

    const get = await trabajador.fetch(
        crearPeticion(undefined, { metodo: 'GET' }),
        entorno,
    );
    const otra = await trabajador.fetch(
        crearPeticion(undefined, { ruta: '/asistente/otra' }),
        entorno,
    );
    const opciones = await trabajador.fetch(
        crearPeticion(undefined, { metodo: 'OPTIONS' }),
        entorno,
    );

    expect(get.status).toBe(404);
    expect(await cuerpoDe(get)).toEqual({ error: 'no_encontrado' });
    expect(otra.status).toBe(404);
    expect(opciones.status).toBe(204);
    expect(opciones.headers.get('Access-Control-Allow-Origin')).toBeNull();
});

test.each([
    ['ráfaga', { rafaga: false }],
    ['minuto', { minuto: false }],
])(
    'el límite por %s responde 429 con su mensaje y la IP como clave',
    async (_caso, limites) => {
        const entorno = crearEntorno(undefined, limites);

        const respuesta = await trabajador.fetch(crearPeticion(), entorno);

        expect(respuesta.status).toBe(429);
        expect(await cuerpoDe(respuesta)).toEqual({
            error: 'limite',
            mensaje:
                'Hiciste muchas preguntas seguidas. Espera un minuto y vuelve a intentarlo.',
        });
        expect(entorno.AI.run).not.toHaveBeenCalled();
        expect(entorno.LIMITE_RAFAGA.limit).toHaveBeenCalledWith({
            key: '203.0.113.7',
        });
    },
);

test('una pregunta de 501 caracteres responde 413 y un JSON roto, 400', async () => {
    const entorno = crearEntorno();

    const larga = await trabajador.fetch(
        crearPeticion({ pregunta: 'a'.repeat(501) }),
        entorno,
    );
    const rota = await trabajador.fetch(crearPeticion('{pregunta'), entorno);

    expect(larga.status).toBe(413);
    expect(await cuerpoDe(larga)).toMatchObject({ error: 'largo' });
    expect(rota.status).toBe(400);
    expect(await cuerpoDe(rota)).toMatchObject({ error: 'validacion' });
    expect(entorno.AI.run).not.toHaveBeenCalled();
});

test.each([
    [
        'el contexto responde 500',
        () => {
            fetchFalso.mockResolvedValue(
                new Response('error', { status: 500 }),
            );
        },
    ],
    [
        'el contexto lanza',
        () => {
            fetchFalso.mockRejectedValue(new TypeError('sin red'));
        },
    ],
])('503 «no disponible» si %s', async (_caso, preparar) => {
    preparar();
    const entorno = crearEntorno();

    const respuesta = await trabajador.fetch(crearPeticion(), entorno);

    expect(respuesta.status).toBe(503);
    expect(await cuerpoDe(respuesta)).toEqual({
        error: 'no_disponible',
        mensaje: MENSAJE_NO_DISPONIBLE,
    });
    expect(entorno.AI.run).not.toHaveBeenCalled();
});

test.each([
    [
        'la IA lanza (ocupada o sin cuota)',
        vi.fn<Entorno['AI']['run']>(async () => {
            throw new Error('3040: Capacity temporarily exceeded');
        }),
    ],
    [
        'la IA responde vacío',
        vi.fn<Entorno['AI']['run']>(async () => ({ response: '   ' })),
    ],
    [
        'la IA responde algo sin texto',
        vi.fn<Entorno['AI']['run']>(async () => ({ otra: 'cosa' })),
    ],
])('503 «no disponible» si %s', async (_caso, run) => {
    const respuesta = await trabajador.fetch(
        crearPeticion(),
        crearEntorno(run),
    );

    expect(respuesta.status).toBe(503);
    expect(await cuerpoDe(respuesta)).toEqual({
        error: 'no_disponible',
        mensaje: MENSAJE_NO_DISPONIBLE,
    });
});

test('503 si la IA tarda más de 8 segundos', async () => {
    vi.useFakeTimers();
    const run = vi.fn<Entorno['AI']['run']>(() => new Promise(() => {}));

    const pendiente = trabajador.fetch(crearPeticion(), crearEntorno(run));
    await vi.advanceTimersByTimeAsync(8000);
    const respuesta = await pendiente;

    expect(run).toHaveBeenCalled();
    expect(respuesta.status).toBe(503);
});

test('una pregunta personal responde la negativa sin llamar a la IA ni al contexto', async () => {
    const entorno = crearEntorno();

    const respuesta = await trabajador.fetch(
        crearPeticion({ pregunta: '¿Cuál es mi puntaje?', historial: [] }),
        entorno,
    );
    const cuerpo = await cuerpoDe(respuesta);

    expect(respuesta.status).toBe(200);
    expect(cuerpo.tipo).toBe('datos_personales');
    expect(cuerpo.respuesta).toContain('Mis postulaciones');
    expect(cuerpo.enlaces).toEqual([]);
    expect(entorno.AI.run).not.toHaveBeenCalled();
    expect(fetchFalso).not.toHaveBeenCalled();
});

test('la IA recibe el modelo, las instrucciones, el contexto, el historial y la pregunta sin datos personales', async () => {
    const entorno = crearEntorno();

    await trabajador.fetch(
        crearPeticion({
            pregunta:
                '¿Hasta cuándo puedo postular? Mi correo es ana@correo.pe',
            historial: [
                { rol: 'usuario', texto: 'Hola, mi celular es 987654321' },
                { rol: 'asistente', texto: 'Hola, ¿en qué te ayudo?' },
            ],
            municipalidad: 'munipampa',
            convocatoria: 101,
        }),
        entorno,
    );

    expect(entorno.AI.run).toHaveBeenCalledTimes(1);
    const [modelo, entrada, opciones] = entorno.AI.run.mock.calls[0];
    const { messages, ...parametros } = entrada as {
        messages: { role: string; content: string }[];
    };

    expect(modelo).toBe('@cf/prueba/modelo');
    expect(opciones).toEqual({ rejectIfBusy: true });
    expect(parametros).toEqual({
        chat_template_kwargs: { enable_thinking: false },
        temperature: 0.2,
        max_tokens: 400,
    });
    expect(messages.map(({ role }) => role)).toEqual([
        'system',
        'user',
        'assistant',
        'user',
    ]);
    expect(messages[0].content).toContain(REGLA_DE_ESTADO);
    expect(messages[0].content).toContain('CAS-001-2026');
    expect(messages[0].content).toContain('12/12/2026 23:59');
    expect(messages[1].content).toBe('Hola, mi celular es [dato omitido]');
    expect(messages[3].content).toBe(
        '¿Hasta cuándo puedo postular? Mi correo es [dato omitido]',
    );
    expect(JSON.stringify(messages)).not.toContain('ana@correo.pe');
    expect(JSON.stringify(messages)).not.toContain('987654321');
});

test('el contexto se pide filtrado y con la caché del borde', async () => {
    await trabajador.fetch(crearPeticion(), crearEntorno());
    await trabajador.fetch(
        crearPeticion({ pregunta: '¿Cómo creo mi cuenta?' }),
        crearEntorno(),
    );

    const [filtrada, opciones] = fetchFalso.mock.calls[0];
    const [sinFiltros] = fetchFalso.mock.calls[1];

    expect(filtrada).toBe(
        `${ORIGEN}/convocatorias/contexto-asistente?municipalidad=munipampa&convocatoria=101`,
    );
    expect(opciones).toMatchObject({
        cf: { cacheTtl: 300, cacheEverything: true },
    });
    expect(sinFiltros).toBe(`${ORIGEN}/convocatorias/contexto-asistente`);
});

test('URL_CONTEXTO reemplaza al origen de la petición', async () => {
    await trabajador.fetch(crearPeticion(), {
        ...crearEntorno(),
        URL_CONTEXTO: 'http://municas.local/convocatorias/contexto-asistente',
    });

    expect(fetchFalso.mock.calls[0][0]).toBe(
        'http://municas.local/convocatorias/contexto-asistente?municipalidad=munipampa&convocatoria=101',
    );
});

test('la respuesta no lleva URLs aunque la IA las escriba, y los enlaces salen solo del contexto', async () => {
    const run = vi.fn<Entorno['AI']['run']>(async () => ({
        response:
            'Revisa https://malicioso.example/postula y [este enlace](http://otro.example) o www.falso.example. También está CAS-003-2026 y CAS-999-2026.',
    }));

    const respuesta = await trabajador.fetch(
        crearPeticion(),
        crearEntorno(run),
    );
    const cuerpo = (await cuerpoDe(respuesta)) as {
        respuesta: string;
        enlaces: { titulo: string; url: string }[];
        tipo: string;
    };

    expect(respuesta.status).toBe(200);
    expect(cuerpo.tipo).toBe('respuesta');
    expect(cuerpo.respuesta).not.toMatch(/https?:|www\.|\.example/);
    expect(cuerpo.respuesta).toContain('este enlace');
    expect(cuerpo.enlaces).toEqual([
        {
            titulo: 'CAS-001-2026 · Municipalidad Distrital de Pampa Verde',
            url: 'https://municas.test/munipampa/convocatorias/101',
        },
        {
            titulo: 'CAS-003-2026 · Municipalidad Distrital de Pampa Verde',
            url: 'https://municas.test/munipampa/convocatorias/103',
        },
    ]);
});

test('acepta la salida del modelo como choices[0].message.content', async () => {
    const run = vi.fn<Entorno['AI']['run']>(async () => ({
        choices: [
            {
                message: {
                    content: 'La convocatoria CAS-002-2026 está en evaluación.',
                },
            },
        ],
    }));

    const respuesta = await trabajador.fetch(
        crearPeticion({ pregunta: '¿En qué va CAS-002-2026?' }),
        crearEntorno(run),
    );
    const cuerpo = await cuerpoDe(respuesta);

    expect(cuerpo.respuesta).toBe(
        'La convocatoria CAS-002-2026 está en evaluación.',
    );
    expect(cuerpo.enlaces).toEqual([
        {
            titulo: 'CAS-002-2026 · Municipalidad Distrital de Pampa Verde',
            url: 'https://municas.test/munipampa/convocatorias/102',
        },
    ]);
});

test('todas las respuestas llevan Cache-Control: no-store', async () => {
    const entorno = crearEntorno();
    const respuestas = await Promise.all([
        trabajador.fetch(crearPeticion(), entorno),
        trabajador.fetch(crearPeticion({ pregunta: '¿Pasé?' }), entorno),
        trabajador.fetch(
            crearPeticion(undefined, { origen: 'https://x.com' }),
            entorno,
        ),
        trabajador.fetch(crearPeticion(undefined, { metodo: 'GET' }), entorno),
        trabajador.fetch(
            crearPeticion(undefined, { metodo: 'OPTIONS' }),
            entorno,
        ),
        trabajador.fetch(crearPeticion({ pregunta: '' }), entorno),
    ]);

    for (const respuesta of respuestas) {
        expect(respuesta.headers.get('Cache-Control')).toBe('no-store');
    }
});

test('no escribe en la consola el contenido de las preguntas ni de las respuestas', async () => {
    const espias = (['log', 'info', 'warn', 'error', 'debug'] as const).map(
        (metodo) => vi.spyOn(console, metodo).mockImplementation(() => {}),
    );

    await trabajador.fetch(crearPeticion(), crearEntorno());
    await trabajador.fetch(
        crearPeticion(),
        crearEntorno(
            vi.fn<Entorno['AI']['run']>(async () => {
                throw new Error('falla');
            }),
        ),
    );

    const escrito = JSON.stringify(espias.flatMap((espia) => espia.mock.calls));

    expect(escrito).not.toContain('postular');
    espias.forEach((espia) => espia.mockRestore());
});

test('la respuesta sale sin Markdown: sin **, __, encabezados # ni backticks, con guiones y saltos de línea', async () => {
    const run = vi.fn<Entorno['AI']['run']>(async () => ({
        response:
            '## Requisitos de CAS-001-2026\n**Formación académica:** título de __bachiller__.\n- Experiencia: `2 años`\n- Curso de **ofimática**',
    }));
    const entorno = crearEntorno(run);

    const respuesta = await trabajador.fetch(crearPeticion(), entorno);
    const cuerpo = await cuerpoDe(respuesta);
    const [, entrada] = run.mock.calls[0];
    const { messages } = entrada as { messages: { content: string }[] };

    expect(respuesta.status).toBe(200);
    expect(cuerpo.respuesta).toBe(
        'Requisitos de CAS-001-2026\nFormación académica: título de bachiller.\n- Experiencia: 2 años\n- Curso de ofimática',
    );
    expect(messages[0].content).toContain(REGLA_DE_FORMATO);
});

test('una respuesta sin Markdown queda igual', async () => {
    const texto =
        'Para CAS-001-2026 necesitas:\n- Título de bachiller.\n- Dos años de experiencia.\nPuedes postular hasta el 12/12/2026 23:59.';
    const run = vi.fn<Entorno['AI']['run']>(async () => ({ response: texto }));

    const respuesta = await trabajador.fetch(
        crearPeticion(),
        crearEntorno(run),
    );

    expect((await cuerpoDe(respuesta)).respuesta).toBe(texto);
});

test('las viñetas «* » y «+ » al inicio de línea salen como guiones, con o sin sangría, y un asterisco dentro del texto queda', async () => {
    const run = vi.fn<Entorno['AI']['run']>(async () => ({
        response:
            'Requisitos de CAS-001-2026:\n* Título de bachiller.\n  + Colegiatura vigente.\n+ **Experiencia:** 2 años.\n- Nota: la experiencia * 2 vale doble.',
    }));

    const respuesta = await trabajador.fetch(
        crearPeticion(),
        crearEntorno(run),
    );

    expect((await cuerpoDe(respuesta)).respuesta).toBe(
        'Requisitos de CAS-001-2026:\n- Título de bachiller.\n- Colegiatura vigente.\n- Experiencia: 2 años.\n- Nota: la experiencia * 2 vale doble.',
    );
});
