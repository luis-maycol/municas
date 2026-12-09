/**
 * Lógica del asistente virtual del portal, separada del panel para probarla con funciones puras
 * (FR-023, FR-025, R-128, contracts/asistente §3). La URL del Worker llega por prop desde el
 * servidor (`MUNICAS_ASISTENTE_URL`): no es una ruta de Laravel, así que no aplica Wayfinder.
 */

export const LARGO_MAXIMO = 500;
export const TURNOS_MAXIMOS = 6;
export const TIEMPO_MAXIMO_MS = 10000;

export interface TurnoDelAsistente {
    rol: 'usuario' | 'asistente';
    texto: string;
}

export interface EnlaceDelAsistente {
    titulo: string;
    url: string;
}

export interface RespuestaDelAsistente {
    respuesta: string;
    enlaces: EnlaceDelAsistente[];
    tipo: 'respuesta' | 'datos_personales';
}

export interface DatosDeLaPregunta {
    pregunta: string;
    historial: TurnoDelAsistente[];
    municipalidad: string | null;
    convocatoria: number | null;
}

export type ResultadoDelAsistente =
    | { ok: true; respuesta: RespuestaDelAsistente }
    | { ok: false; mensaje: string };

const MENSAJES = {
    400: 'Revisa tu pregunta e inténtalo de nuevo.',
    413: `Escribe tu pregunta en ${LARGO_MAXIMO} caracteres como máximo.`,
    429: 'Hiciste muchas preguntas seguidas. Espera un minuto y vuelve a intentarlo.',
    noDisponible:
        'El asistente no está disponible en este momento. Revisa la convocatoria o vuelve a intentarlo más tarde.',
    red: 'No hay conexión. Revisa tu internet y vuelve a intentarlo.',
    tiempo: 'El asistente tardó demasiado en responder. Vuelve a intentarlo en un momento.',
} as const;

/**
 * El error de la pregunta, o nulo si se puede enviar.
 */
export function validarPregunta(texto: string): string | null {
    const pregunta = texto.trim();

    if (pregunta === '') {
        return 'Escribe tu pregunta.';
    }

    return pregunta.length > LARGO_MAXIMO ? MENSAJES[413] : null;
}

/**
 * Historial que se envía al Worker: los 6 últimos turnos. Vive solo en la página (FR-024).
 */
export function agregarTurno(
    historial: TurnoDelAsistente[],
    turno: TurnoDelAsistente,
): TurnoDelAsistente[] {
    return [...historial, turno].slice(-TURNOS_MAXIMOS);
}

/**
 * Mensaje para el panel según el estado HTTP, la red caída o el tiempo agotado.
 */
export function mensajeDeError(estado: number | 'red' | 'tiempo'): string {
    switch (estado) {
        case 400:
        case 413:
        case 429:
            return MENSAJES[estado];
        case 'red':
        case 'tiempo':
            return MENSAJES[estado];
        default:
            return MENSAJES.noDisponible;
    }
}

function esRespuesta(valor: unknown): valor is RespuestaDelAsistente {
    if (typeof valor !== 'object' || valor === null) {
        return false;
    }

    const { respuesta, enlaces, tipo } = valor as Record<string, unknown>;

    return (
        typeof respuesta === 'string' &&
        Array.isArray(enlaces) &&
        (tipo === 'respuesta' || tipo === 'datos_personales')
    );
}

/**
 * Envía la pregunta al Worker con un tiempo máximo de 10 s (FR-025). Nunca lanza: devuelve la
 * respuesta o el mensaje de error para el panel. `senal` cancela la petición (al cerrar el panel).
 */
export async function preguntar(
    url: string,
    datos: DatosDeLaPregunta,
    senal?: AbortSignal,
): Promise<ResultadoDelAsistente> {
    const controlador = new AbortController();
    const temporizador = setTimeout(
        () => controlador.abort(),
        TIEMPO_MAXIMO_MS,
    );
    const cancelar = () => controlador.abort();
    senal?.addEventListener('abort', cancelar);

    try {
        const respuesta = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
            },
            body: JSON.stringify(datos),
            signal: controlador.signal,
        });

        if (!respuesta.ok) {
            return { ok: false, mensaje: mensajeDeError(respuesta.status) };
        }

        const cuerpo: unknown = await respuesta.json().catch(() => null);

        return esRespuesta(cuerpo)
            ? { ok: true, respuesta: cuerpo }
            : { ok: false, mensaje: MENSAJES.noDisponible };
    } catch {
        return {
            ok: false,
            mensaje: mensajeDeError(
                controlador.signal.aborted ? 'tiempo' : 'red',
            ),
        };
    } finally {
        clearTimeout(temporizador);
        senal?.removeEventListener('abort', cancelar);
    }
}
