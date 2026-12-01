import type { DeclaracionMarcada, Paso } from '@/lib/pasos-del-asistente';

/** Props de `postulacion/asistente` (contracts/rutas-http.md de la 005). */

export type RequisitoDelPuesto = {
    id: number;
    grupo: string;
    grupo_etiqueta: string;
    descripcion: string;
};

export type PuestoDelAsistente = {
    id: number;
    cargo: string;
    unidad_organica: string;
    plazas: number;
    remuneracion_centimos: number;
    requisitos: RequisitoDelPuesto[];
};

export type EstadoPostulacion = 'borrador' | 'enviada' | 'retirada';

export type VersionVigente = {
    numero: number;
    enviada_en: string;
    huella: string;
    sello: string | null;
    constancia_lista: boolean;
};

export type BorradorDePostulacion = {
    respuestas: Record<string, { declaracion?: string } | undefined>;
    bonificaciones: string[];
    declaraciones: DeclaracionMarcada[];
};

export type PostulacionDelAsistente = {
    codigo: string;
    estado: EstadoPostulacion;
    puesto_id: number;
    borrador: BorradorDePostulacion;
    revision: number;
    cambios_sin_enviar: boolean;
    version_vigente: VersionVigente | null;
};

export type ConvocatoriaDelAsistente = {
    id: number;
    codigo: string;
    municipalidad: { slug: string; razon_social: string; estado: string };
    estado_efectivo: string;
    estado_etiqueta: string;
    postulacion_inicio_en: string | null;
    postulacion_cierre_en: string | null;
    bonificaciones: { discapacidad: boolean; ffaa: boolean };
};

export type PerfilDelAsistente = {
    dni: string | null;
    nombres: string | null;
    fecha_nacimiento: string;
};

export type PropsDelAsistente = {
    convocatoria: ConvocatoriaDelAsistente;
    disponibilidad: { puede_postular: boolean; motivo: string | null };
    puestos: PuestoDelAsistente[];
    postulacion: PostulacionDelAsistente | null;
    perfil: PerfilDelAsistente;
    paso: Paso;
    aviso_cierre_minutos: number;
    hora_servidor: string;
};

/** Identificadores de la ruta para Wayfinder: `[slug, convocatoria]`. */
export type RutaDeLaConvocatoria = [
    municipalidad: string,
    convocatoria: number,
];
