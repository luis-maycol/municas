/**
 * Montos en soles (R-21): céntimos enteros con IGV incluido, mostrados con coma para miles
 * y punto decimal, como el SIAF. Se arma con enteros y cadenas, sin Intl.NumberFormat,
 * para que no dependa de los datos de localización del navegador. Espejo de
 * App\Services\FormatoDeSoles.
 */

function agruparMiles(soles: number): string {
    return String(soles).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
}

/**
 * «S/ 2,900.00».
 */
export function formatearSoles(centimos: number): string {
    const soles = Math.trunc(centimos / 100);
    const resto = String(centimos % 100).padStart(2, '0');

    return `S/ ${agruparMiles(soles)}.${resto}`;
}

/**
 * Variante de la landing: «S/ 2,900» si los céntimos son 0; si no, igual que formatearSoles.
 */
export function formatearSolesCorto(centimos: number): string {
    if (centimos % 100 === 0) {
        return `S/ ${agruparMiles(centimos / 100)}`;
    }

    return formatearSoles(centimos);
}

/**
 * Remuneración mensual de un puesto CAS (FR-002): mismo formato que los precios, «S/ 2,500.00».
 * Es un sueldo, no un precio de MuniCAS: no lleva la nota «incluye IGV» de los planes (002).
 */
export function formatearRemuneracion(centimos: number): string {
    return formatearSoles(centimos);
}
