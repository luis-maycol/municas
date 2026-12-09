/**
 * Tipos del Worker del asistente virtual (feature 007, R-126, contracts/asistente §2). Sin
 * `@cloudflare/workers-types`: se declaran a mano solo los bindings que se usan, para no agregar
 * dependencias.
 */

/** Binding de Workers AI (`ai` en wrangler.jsonc). */
export interface Ai {
    run(
        modelo: string,
        entrada: unknown,
        opciones?: { rejectIfBusy?: boolean },
    ): Promise<unknown>;
}

/** Binding de Rate Limiting (`ratelimits` en wrangler.jsonc). */
export interface RateLimit {
    limit(opciones: { key: string }): Promise<{ success: boolean }>;
}

/** Variables y bindings del Worker. */
export interface Entorno {
    AI: Ai;
    LIMITE_MINUTO: RateLimit;
    LIMITE_RAFAGA: RateLimit;
    /** ID del modelo de Workers AI (`vars.MODELO`). */
    MODELO: string;
    /** Ruta del contexto público en Laravel (`vars.RUTA_CONTEXTO`). */
    RUTA_CONTEXTO: string;
    /** URL completa del contexto; solo en desarrollo. Sin ella, el origen de la petición + `RUTA_CONTEXTO`. */
    URL_CONTEXTO?: string;
}

/** Un turno de la conversación que guarda la página (6 como máximo). */
export interface Turno {
    rol: 'usuario' | 'asistente';
    texto: string;
}

/** Cuerpo de `POST /asistente/preguntar` ya validado. */
export interface Peticion {
    pregunta: string;
    historial: Turno[];
    municipalidad: string | null;
    convocatoria: number | null;
}

/** Enlace a una convocatoria del contexto, armado por el Worker (nunca por la IA). */
export interface Enlace {
    titulo: string;
    url: string;
}

/** Respuesta 200: de la IA o la negativa fija por datos personales. */
export interface Respuesta {
    respuesta: string;
    enlaces: Enlace[];
    tipo: 'respuesta' | 'datos_personales';
}

/** Respuestas de error (400, 403, 404, 413, 429 y 503). */
export interface RespuestaDeError {
    error:
        | 'validacion'
        | 'origen'
        | 'no_encontrado'
        | 'largo'
        | 'limite'
        | 'no_disponible';
    mensaje?: string;
}
