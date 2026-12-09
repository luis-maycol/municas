import type { Peticion, Turno } from './tipos';

/**
 * Validación del cuerpo de `POST /asistente/preguntar` (FR-023, R-126, contracts/asistente §2).
 * Los mismos límites que valida el widget antes de enviar (resources/js/lib/asistente.ts).
 */

export const LARGO_MAXIMO = 500;
export const TURNOS_MAXIMOS = 6;

const PATRON_DE_MUNICIPALIDAD = /^[a-z0-9-]{3,40}$/;

export const MENSAJE_DE_VALIDACION = 'Revisa tu pregunta e inténtalo de nuevo.';
export const MENSAJE_DE_LARGO = `Escribe tu pregunta en ${LARGO_MAXIMO} caracteres como máximo.`;

export type ResultadoDeValidacion =
    | { ok: true; peticion: Peticion }
    | { ok: false; error: 'validacion' | 'largo'; mensaje: string };

const invalida: ResultadoDeValidacion = {
    ok: false,
    error: 'validacion',
    mensaje: MENSAJE_DE_VALIDACION,
};

function esObjeto(valor: unknown): valor is Record<string, unknown> {
    return typeof valor === 'object' && valor !== null && !Array.isArray(valor);
}

function turnoValido(valor: unknown): valor is Turno {
    return (
        esObjeto(valor) &&
        (valor.rol === 'usuario' || valor.rol === 'asistente') &&
        typeof valor.texto === 'string' &&
        valor.texto.length <= LARGO_MAXIMO
    );
}

/**
 * La petición tipada, o el error: `largo` solo si la pregunta pasa de 500 caracteres (413); todo
 * lo demás es `validacion` (400).
 */
export function validar(cuerpo: unknown): ResultadoDeValidacion {
    if (!esObjeto(cuerpo) || typeof cuerpo.pregunta !== 'string') {
        return invalida;
    }

    const pregunta = cuerpo.pregunta.trim();

    if (pregunta === '') {
        return invalida;
    }

    if (pregunta.length > LARGO_MAXIMO) {
        return { ok: false, error: 'largo', mensaje: MENSAJE_DE_LARGO };
    }

    const historial = cuerpo.historial ?? [];

    if (
        !Array.isArray(historial) ||
        historial.length > TURNOS_MAXIMOS ||
        !historial.every(turnoValido)
    ) {
        return invalida;
    }

    const municipalidad = cuerpo.municipalidad ?? null;
    const convocatoria = cuerpo.convocatoria ?? null;

    if (
        municipalidad !== null &&
        (typeof municipalidad !== 'string' ||
            !PATRON_DE_MUNICIPALIDAD.test(municipalidad))
    ) {
        return invalida;
    }

    if (
        convocatoria !== null &&
        (typeof convocatoria !== 'number' ||
            !Number.isSafeInteger(convocatoria) ||
            convocatoria < 1)
    ) {
        return invalida;
    }

    return {
        ok: true,
        peticion: {
            pregunta,
            historial: historial.map(({ rol, texto }) => ({ rol, texto })),
            municipalidad,
            convocatoria,
        },
    };
}
