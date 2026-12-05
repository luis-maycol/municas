/**
 * Huella SHA-256 de un sustento, calculada en el navegador con Web Crypto antes de subirlo
 * (R-86): el servidor la guarda como declarada y el trabajo de verificación la compara con la
 * real. Así la huella del expediente cubre los bytes de cada PDF aunque la verificación termine
 * después del envío. Sin `crypto.subtle` (un contexto que no es https o un navegador muy antiguo)
 * no se puede subir: se explica con un mensaje claro.
 */

const MENSAJE =
    'Tu navegador no puede calcular la huella del archivo. Usa un navegador actualizado y entra por https.';

export class HuellaNoDisponible extends Error {
    constructor() {
        super(MENSAJE);
        this.name = 'HuellaNoDisponible';
    }
}

export async function huellaDeArchivo(
    archivo: Blob,
    sutil: SubtleCrypto | null = globalThis.crypto?.subtle ?? null,
): Promise<string> {
    if (!sutil) {
        throw new HuellaNoDisponible();
    }

    const resumen = await sutil.digest('SHA-256', await archivo.arrayBuffer());

    return Array.from(new Uint8Array(resumen), (byte) =>
        byte.toString(16).padStart(2, '0'),
    ).join('');
}
