import { obtenerContexto } from './contexto';
import { armarEnlaces, limpiarMarkdown, limpiarUrls } from './enlaces';
import {
    esPersonal,
    NEGATIVA_DE_DATOS_PERSONALES,
    omitirDatos,
} from './filtro-personal';
import { instrucciones } from './instrucciones';
import type {
    Contexto,
    Entorno,
    Peticion,
    Respuesta,
    RespuestaDeError,
} from './tipos';
import { validar } from './validacion';

/**
 * Worker del asistente virtual del portal (feature 007, R-123 a R-126, contracts/asistente §2):
 * `POST /asistente/preguntar` en el mismo dominio del portal. Guardas en este orden: ruta y
 * método → Origin → límites por IP → validación → filtro de datos personales (sin IA) →
 * contexto → IA con 8 s como máximo → limpieza de Markdown, URL y enlaces. No registra el
 * contenido de las preguntas ni de las respuestas (FR-024).
 */

const RUTA = '/asistente/preguntar';
const TIEMPO_MAXIMO_DE_LA_IA = 8000;
const TIEMPO_MAXIMO_DEL_CONTEXTO = 5000;
const BYTES_MAXIMOS_DEL_CUERPO = 16384;

const MENSAJE_LIMITE =
    'Hiciste muchas preguntas seguidas. Espera un minuto y vuelve a intentarlo.';
const MENSAJE_NO_DISPONIBLE =
    'El asistente no está disponible en este momento. Revisa la convocatoria o vuelve a intentarlo más tarde.';

function responder(
    cuerpo: Respuesta | RespuestaDeError,
    estado = 200,
): Response {
    return new Response(JSON.stringify(cuerpo), {
        status: estado,
        headers: {
            'Content-Type': 'application/json; charset=utf-8',
            'Cache-Control': 'no-store',
        },
    });
}

function noDisponible(): Response {
    return responder(
        { error: 'no_disponible', mensaje: MENSAJE_NO_DISPONIBLE },
        503,
    );
}

/**
 * Rechaza si `promesa` no termina en `milisegundos`.
 */
async function conTiempoMaximo<T>(
    promesa: Promise<T>,
    milisegundos: number,
): Promise<T> {
    let temporizador: ReturnType<typeof setTimeout> | undefined;
    const limite = new Promise<never>((_resolver, rechazar) => {
        temporizador = setTimeout(
            () => rechazar(new Error('Tiempo agotado')),
            milisegundos,
        );
    });

    try {
        return await Promise.race([promesa, limite]);
    } finally {
        clearTimeout(temporizador);
    }
}

/**
 * El texto de las dos formas de salida de Workers AI: `{ response }` y la de chat completions
 * (`choices[0].message.content`). Nulo si no hay texto.
 */
function textoDelModelo(salida: unknown): string | null {
    if (typeof salida !== 'object' || salida === null) {
        return null;
    }

    const { response, choices } = salida as {
        response?: unknown;
        choices?: { message?: { content?: unknown } }[];
    };
    const texto =
        typeof response === 'string'
            ? response
            : Array.isArray(choices)
              ? choices[0]?.message?.content
              : null;

    return typeof texto === 'string' && texto.trim() !== '' ? texto : null;
}

function mensajesParaLaIa(peticion: Peticion, contexto: Contexto) {
    return [
        {
            role: 'system',
            content: `${instrucciones(peticion)}\n\nCONTEXTO (JSON):\n${JSON.stringify(contexto)}`,
        },
        ...peticion.historial.map(({ rol, texto }) => ({
            role: rol === 'usuario' ? 'user' : 'assistant',
            content: omitirDatos(texto),
        })),
        { role: 'user', content: omitirDatos(peticion.pregunta) },
    ];
}

async function dentroDelLimite(
    request: Request,
    entorno: Entorno,
): Promise<boolean> {
    const key = request.headers.get('CF-Connecting-IP') ?? 'sin-ip';
    const [rafaga, minuto] = await Promise.all([
        entorno.LIMITE_RAFAGA.limit({ key }),
        entorno.LIMITE_MINUTO.limit({ key }),
    ]);

    return rafaga.success && minuto.success;
}

async function leerCuerpo(request: Request): Promise<unknown> {
    const contentType = request.headers.get('Content-Type') ?? '';

    if (!contentType.toLowerCase().includes('application/json')) {
        return undefined;
    }

    const texto = await request.text();

    if (texto.length > BYTES_MAXIMOS_DEL_CUERPO) {
        return undefined;
    }

    try {
        return JSON.parse(texto) as unknown;
    } catch {
        return undefined;
    }
}

export default {
    async fetch(request: Request, entorno: Entorno): Promise<Response> {
        const url = new URL(request.url);

        if (request.method === 'OPTIONS') {
            return new Response(null, {
                status: 204,
                headers: { 'Cache-Control': 'no-store' },
            });
        }

        if (request.method !== 'POST' || url.pathname !== RUTA) {
            return responder({ error: 'no_encontrado' }, 404);
        }

        if (request.headers.get('Origin') !== url.origin) {
            return responder({ error: 'origen' }, 403);
        }

        if (!(await dentroDelLimite(request, entorno))) {
            return responder({ error: 'limite', mensaje: MENSAJE_LIMITE }, 429);
        }

        const validacion = validar(await leerCuerpo(request));

        if (!validacion.ok) {
            return responder(
                { error: validacion.error, mensaje: validacion.mensaje },
                validacion.error === 'largo' ? 413 : 400,
            );
        }

        const { peticion } = validacion;

        if (esPersonal(peticion.pregunta)) {
            return responder({
                respuesta: NEGATIVA_DE_DATOS_PERSONALES,
                enlaces: [],
                tipo: 'datos_personales',
            });
        }

        let contexto: Contexto;

        try {
            contexto = await conTiempoMaximo(
                obtenerContexto(peticion, entorno, url.origin),
                TIEMPO_MAXIMO_DEL_CONTEXTO,
            );
        } catch {
            return noDisponible();
        }

        let texto: string | null;

        try {
            texto = textoDelModelo(
                await conTiempoMaximo(
                    entorno.AI.run(
                        entorno.MODELO,
                        {
                            messages: mensajesParaLaIa(peticion, contexto),
                            chat_template_kwargs: { enable_thinking: false },
                            temperature: 0.2,
                            max_tokens: 400,
                        },
                        { rejectIfBusy: true },
                    ),
                    TIEMPO_MAXIMO_DE_LA_IA,
                ),
            );
        } catch {
            return noDisponible();
        }

        const respuesta =
            texto === null ? '' : limpiarUrls(limpiarMarkdown(texto));

        if (respuesta === '') {
            return noDisponible();
        }

        return responder({
            respuesta,
            enlaces: armarEnlaces(respuesta, contexto, peticion),
            tipo: 'respuesta',
        });
    },
};
