const formato = new Intl.NumberFormat('es-PE', { maximumFractionDigits: 1 });

const BYTES_POR_MB = 1048576;

/** Tamaño legible de un archivo: «734 KB», «9,5 MB». */
export function tamanoLegible(bytes: number): string {
    if (bytes < BYTES_POR_MB) {
        return `${formato.format(Math.max(1, Math.round(bytes / 1024)))} KB`;
    }

    return `${formato.format(bytes / BYTES_POR_MB)} MB`;
}
