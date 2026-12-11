import { afterEach, expect, test, vi } from 'vite-plus/test';
import {
    agregarTurno,
    mensajeDeError,
    preguntar,
    validarPregunta,
} from '@/lib/asistente';
import type { TurnoDelAsistente } from '@/lib/asistente';

// Rojo esperado hasta T612: resources/js/lib/asistente.ts (FR-023, FR-025, R-128).

const NO_DISPONIBLE =
    'El asistente no está disponible en este momento. Revisa la convocatoria o vuelve a intentarlo más tarde.';

const datos = {
    pregunta: '¿Hasta cuándo puedo postular?',
    historial: [
        { rol: 'usuario', texto: 'Hola' },
        { rol: 'asistente', texto: 'Hola, ¿en qué te ayudo?' },
    ] satisfies TurnoDelAsistente[],
    municipalidad: 'munipampa',
    convocatoria: 101,
};

afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

test('validarPregunta exige texto y 500 caracteres como máximo', () => {
    expect(validarPregunta('')).toBe('Escribe tu pregunta.');
    expect(validarPregunta('   ')).toBe('Escribe tu pregunta.');
    expect(validarPregunta('a'.repeat(500))).toBeNull();
    expect(validarPregunta('a'.repeat(501))).toBe(
        'Escribe tu pregunta en 500 caracteres como máximo.',
    );
});

test('agregarTurno conserva solo los 6 últimos sin cambiar el historial recibido', () => {
    const historial: TurnoDelAsistente[] = Array.from(
        { length: 6 },
        (_, indice) => ({
            rol: indice % 2 === 0 ? 'usuario' : 'asistente',
            texto: `turno ${indice + 1}`,
        }),
    );

    const nuevo = agregarTurno(historial, { rol: 'usuario', texto: 'turno 7' });

    expect(nuevo).toHaveLength(6);
    expect(nuevo[0].texto).toBe('turno 2');
    expect(nuevo[5].texto).toBe('turno 7');
    expect(historial).toHaveLength(6);
});

test.each([
    [400, 'Revisa tu pregunta e inténtalo de nuevo.'],
    [413, 'Escribe tu pregunta en 500 caracteres como máximo.'],
    [
        429,
        'Hiciste muchas preguntas seguidas. Espera un minuto y vuelve a intentarlo.',
    ],
    [503, NO_DISPONIBLE],
    [500, NO_DISPONIBLE],
    ['red', 'No hay conexión. Revisa tu internet y vuelve a intentarlo.'],
    [
        'tiempo',
        'El asistente tardó demasiado en responder. Vuelve a intentarlo en un momento.',
    ],
] as const)('mensajeDeError(%s)', (estado, mensaje) => {
    expect(mensajeDeError(estado)).toBe(mensaje);
});

test('preguntar envía POST JSON con la pregunta, el historial y la página, y devuelve la respuesta', async () => {
    const respuesta = {
        respuesta: 'Puedes postular hasta el 12/12/2026 23:59.',
        enlaces: [
            { titulo: 'CAS-001-2026 · Municipalidad', url: 'https://x/1' },
        ],
        tipo: 'respuesta',
    };
    const fetchFalso = vi.fn<typeof fetch>(
        async () => new Response(JSON.stringify(respuesta), { status: 200 }),
    );
    vi.stubGlobal('fetch', fetchFalso);

    const resultado = await preguntar('/asistente/preguntar', datos);
    const [url, opciones] = fetchFalso.mock.calls[0];

    expect(resultado).toEqual({ ok: true, respuesta });
    expect(url).toBe('/asistente/preguntar');
    expect(opciones?.method).toBe('POST');
    expect(new Headers(opciones?.headers).get('Content-Type')).toBe(
        'application/json',
    );
    expect(JSON.parse(opciones?.body as string)).toEqual(datos);
});

test('preguntar traduce un estado de error a su mensaje', async () => {
    vi.stubGlobal(
        'fetch',
        vi.fn<typeof fetch>(
            async () =>
                new Response(JSON.stringify({ error: 'limite' }), {
                    status: 429,
                }),
        ),
    );

    expect(await preguntar('/asistente/preguntar', datos)).toEqual({
        ok: false,
        mensaje: mensajeDeError(429),
    });
});

test('preguntar responde «sin conexión» si la red falla y «no disponible» si el cuerpo no es válido', async () => {
    vi.stubGlobal(
        'fetch',
        vi.fn<typeof fetch>(async () => {
            throw new TypeError('Failed to fetch');
        }),
    );

    expect(await preguntar('/asistente/preguntar', datos)).toEqual({
        ok: false,
        mensaje: mensajeDeError('red'),
    });

    vi.stubGlobal(
        'fetch',
        vi.fn<typeof fetch>(
            async () => new Response('<html>', { status: 200 }),
        ),
    );

    expect(await preguntar('/asistente/preguntar', datos)).toEqual({
        ok: false,
        mensaje: NO_DISPONIBLE,
    });
});

test('preguntar aborta a los 10 segundos y responde «tiempo agotado»', async () => {
    vi.useFakeTimers();
    let senal: AbortSignal | undefined;
    vi.stubGlobal(
        'fetch',
        vi.fn<typeof fetch>(
            (_url, opciones) =>
                new Promise((_resolver, rechazar) => {
                    senal = opciones?.signal ?? undefined;
                    senal?.addEventListener('abort', () =>
                        rechazar(new DOMException('Abortado', 'AbortError')),
                    );
                }),
        ),
    );

    const pendiente = preguntar('/asistente/preguntar', datos);
    await vi.advanceTimersByTimeAsync(9999);

    expect(senal?.aborted).toBe(false);

    await vi.advanceTimersByTimeAsync(1);

    expect(senal?.aborted).toBe(true);
    expect(await pendiente).toEqual({
        ok: false,
        mensaje: mensajeDeError('tiempo'),
    });
});
