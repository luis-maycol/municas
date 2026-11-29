/**
 * Subida directa de un PDF al almacenamiento con la URL prefirmada que devuelve el servidor
 * (R-67, Regla 4): el archivo nunca pasa por PHP. Usa XMLHttpRequest porque `fetch` no informa
 * el avance de la subida. No se escribe ninguna URL a mano: la URL y las cabeceras llegan del
 * servidor.
 */

export type DestinoDeSubida = {
    url: string;
    headers: Record<string, string>;
};

export type MotivoDeError = 'red' | 'rechazada' | 'cancelada';

const MENSAJES: Record<MotivoDeError, string> = {
    red: 'Se perdió la conexión durante la subida. Se puede reintentar.',
    rechazada:
        'El almacenamiento rechazó el archivo (el enlace pudo vencer). Se puede reintentar.',
    cancelada: 'Se canceló la subida.',
};

export class ErrorDeSubida extends Error {
    readonly motivo: MotivoDeError;

    /** Un error de red o un rechazo se reintentan a mano; una cancelación, no. */
    readonly reintentable: boolean;

    constructor(motivo: MotivoDeError) {
        super(MENSAJES[motivo]);
        this.name = 'ErrorDeSubida';
        this.motivo = motivo;
        this.reintentable = motivo !== 'cancelada';
    }
}

export type SubidaDirecta = {
    promesa: Promise<void>;
    cancelar: () => void;
};

type Opciones = {
    /** Avance en porcentaje entero, de 0 a 100. */
    alAvanzar?: (porcentaje: number) => void;
};

export function subirDirecto(
    archivo: Blob,
    destino: DestinoDeSubida,
    opciones: Opciones = {},
): SubidaDirecta {
    const peticion = new XMLHttpRequest();

    const promesa = new Promise<void>((resolver, rechazar) => {
        peticion.open('PUT', destino.url);

        for (const [nombre, valor] of Object.entries(destino.headers)) {
            peticion.setRequestHeader(nombre, valor);
        }

        peticion.upload.onprogress = (evento) => {
            if (evento.lengthComputable && evento.total > 0) {
                opciones.alAvanzar?.(
                    Math.floor((evento.loaded / evento.total) * 100),
                );
            }
        };

        peticion.onload = () => {
            if (peticion.status >= 200 && peticion.status < 300) {
                resolver();
            } else {
                rechazar(new ErrorDeSubida('rechazada'));
            }
        };

        peticion.onerror = () => rechazar(new ErrorDeSubida('red'));
        peticion.onabort = () => rechazar(new ErrorDeSubida('cancelada'));

        peticion.send(archivo);
    });

    return { promesa, cancelar: () => peticion.abort() };
}
