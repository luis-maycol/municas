/**
 * Un valor del `detalle` o de los cambios de la auditoría, como lo lee una persona: los
 * booleanos como «Sí» o «No» y lo vacío como «—».
 */
export function valorLegible(valor: unknown): string {
    if (valor === null || valor === undefined) {
        return '—';
    }

    if (typeof valor === 'boolean') {
        return valor ? 'Sí' : 'No';
    }

    if (typeof valor === 'string' || typeof valor === 'number') {
        return String(valor);
    }

    return JSON.stringify(valor);
}
