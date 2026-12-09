/**
 * Puntajes de la entrevista (FR-011, FR-012). Todo es entero en centésimas (12,50 puntos =
 * 1250): el texto se convierte con una expresión regular y aritmética de enteros, nunca con
 * `parseFloat`, para que la suma y la comparación con el mínimo coincidan con las del servidor.
 */

export const CRITERIOS = [
    { clave: 'experiencia', etiqueta: 'Experiencia' },
    { clave: 'conocimiento', etiqueta: 'Conocimiento del puesto' },
    { clave: 'cultura', etiqueta: 'Cultura general' },
    { clave: 'razonamiento', etiqueta: 'Razonamiento' },
] as const;

export type ClaveDeCriterio = (typeof CRITERIOS)[number]['clave'];

export type EstadoCalculado = 'aprobada' | 'desaprobada';

const PUNTAJE = /^(\d{1,7})(?:[.,](\d{1,2}))?$/;

/** Texto como «12,5» o «12.5» a centésimas, o `null` si no es un puntaje válido. */
export function aCentesimas(texto: string): number | null {
    const partes = PUNTAJE.exec(texto.trim());

    if (partes === null) {
        return null;
    }

    return Number(partes[1]) * 100 + Number((partes[2] ?? '').padEnd(2, '0'));
}

/** Centésimas como se leen en pantalla: «12,50». */
export function formatearPuntaje(centesimas: number): string {
    const resto = String(centesimas % 100).padStart(2, '0');

    return `${Math.floor(centesimas / 100)},${resto}`;
}

/** Suma de los cuatro criterios, o `null` si alguno falta o no es válido. */
export function sumarCriterios(
    criterios: Record<ClaveDeCriterio, string>,
): number | null {
    let suma = 0;

    for (const { clave } of CRITERIOS) {
        const valor = aCentesimas(criterios[clave]);

        if (valor === null) {
            return null;
        }

        suma += valor;
    }

    return suma;
}

/** Aprueba con el mínimo exacto (FR-012). */
export function decidirEstado(suma: number, minimo: number): EstadoCalculado {
    return suma >= minimo ? 'aprobada' : 'desaprobada';
}
