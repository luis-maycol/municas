import type { EstadoConvocatoria } from '@/types/convocatorias';
import type { ExpedienteEnviado, SustentoEnviado } from '@/types/postulacion';

/** Props de las páginas `seleccion/*` (contracts/rutas-http.md de la 005). */

export type ConvocatoriaDeLaLista = {
    id: number;
    codigo: string;
    estado_efectivo: EstadoConvocatoria;
    estado_etiqueta: string;
    postulacion_cierre_en: string | null;
};

export type ConvocatoriaDeSeleccion = ConvocatoriaDeLaLista & {
    /** `null`: esta cuenta aún no puede ver nada de ella (evaluador antes del cierre). */
    postulaciones_enviadas: number | null;
};

export type Bonificacion = 'discapacidad' | 'ffaa';

export type FilaDeSeleccion = {
    id: number;
    codigo: string;
    dni: string;
    nombres: string;
    puesto: string;
    ultimo_envio_en: string;
    numero: number;
    bonificaciones: Bonificacion[];
    sustentos: {
        total: number;
        verificados: number;
        en_verificacion: number;
        rechazados: number;
    };
};

export type PropsDeLaLista = {
    convocatoria: ConvocatoriaDeLaLista;
    cerrada: boolean;
    conteo: {
        puestos: { id: number; cargo: string; enviadas: number }[];
        total: number;
        retiradas: number;
    };
    postulaciones: {
        data: FilaDeSeleccion[];
        total: number;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    } | null;
    filtros: { puesto: number | null; buscar: string };
};

export type ExpedienteDeSeleccion = Omit<ExpedienteEnviado, 'aceptaciones'> & {
    bonificaciones: {
        tipo: Bonificacion;
        etiqueta: string;
        sustentos: SustentoEnviado[];
    }[];
    aceptaciones: {
        titulo: string;
        aceptada_en: string;
        /** `null` en un formato de la convocatoria: lo identifica su huella. */
        version: string | null;
        sha256: string;
    }[];
};
