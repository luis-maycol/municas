import type {
    DeclaracionMarcada,
    EstadoDeSustento,
    Paso,
} from '@/lib/pasos-del-asistente';
import type { EstadoConvocatoria } from '@/types/convocatorias';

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

export type RespuestaDelBorrador = {
    declaracion?: string;
    formaciones?: number[];
    experiencias?: number[];
};

export type BorradorDePostulacion = {
    respuestas: Record<string, RespuestaDelBorrador | undefined>;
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
    formatos: FormatoDeLaConvocatoria[];
};

/** Formato de declaración jurada verificado de la convocatoria (FR-019). */
export type FormatoDeLaConvocatoria = {
    id: number;
    nombre: string;
    sha256: string;
};

/** Texto legal vigente, ya rellenado con la municipalidad (R-89). */
export type TextoLegalDelAsistente = {
    id: number;
    tipo: 'declaracion_ley' | 'consentimiento_datos';
    clave: string;
    version: string;
    titulo: string;
    contenido: string;
    sha256: string;
};

export type EntradaDelPerfil = { id: number; descripcion: string };

export type PerfilDelAsistente = {
    dni: string | null;
    nombres: string | null;
    fecha_nacimiento: string;
    formaciones: EntradaDelPerfil[];
    experiencias: EntradaDelPerfil[];
};

export type SustentoDelBorrador = {
    id: number;
    requisito_id: number | null;
    bonificacion: string | null;
    nombre: string;
    tamano: number;
    estado: EstadoDeSustento;
    estado_etiqueta: string;
    paginas: number | null;
    motivo: string | null;
};

export type LimitesDelExpediente = {
    archivo_bytes: number;
    expediente_bytes: number;
    archivos: number;
    usado_bytes: number;
    usados: number;
};

/** Sustento de la versión enviada con su estado actual (FR-027). */
export type SustentoEnviado = {
    id: number;
    nombre: string;
    tamano: number;
    estado: EstadoDeSustento | null;
    estado_etiqueta: string | null;
    paginas: number | null;
    motivo: string | null;
    disponible: boolean;
};

/** Versión vigente en solo lectura: sale de la foto del envío, no del borrador. */
export type ExpedienteEnviado = {
    numero: number;
    enviada_en: string;
    huella: string;
    sello: string | null;
    constancia_lista: boolean;
    puesto: string;
    /** El contenido personal se eliminó al cumplir el plazo de retención (FR-040). */
    datos_suprimidos?: boolean;
    identidad: { dni: string; nombres: string; fecha_nacimiento: string };
    requisitos: {
        id: number;
        grupo_etiqueta: string;
        texto: string;
        declaracion: string;
        formaciones: string[];
        experiencias: string[];
        sustentos: SustentoEnviado[];
    }[];
    bonificaciones: {
        tipo: string;
        etiqueta: string;
        sustentos: SustentoEnviado[];
    }[];
    aceptaciones: { titulo: string; aceptada_en: string }[];
};

/** Fila de `postulante/postulaciones/index` (FR-027). */
export type FilaDeMisPostulaciones = {
    codigo: string;
    municipalidad: { slug: string; razon_social: string; estado: string };
    convocatoria: {
        id: number;
        codigo: string;
        estado_efectivo: EstadoConvocatoria;
        estado_etiqueta: string;
        postulacion_cierre_en: string | null;
    };
    puesto: string;
    estado: EstadoPostulacion;
    cambios_sin_enviar: boolean;
    ultimo_envio_en: string | null;
    version_vigente: { numero: number; constancia_lista: boolean } | null;
    sustentos_rechazados: number;
    /** Resultado de la última etapa publicada; `null` si todavía no se publicó nada. */
    resultado?: ResumenDeResultado | null;
};

export type ResumenDeResultado = {
    etapa: string;
    etapa_etiqueta: string;
    resultado: string;
    resultado_etiqueta: string;
    plazo_abierto: boolean;
    plazo_fin_en: string | null;
    reclamo_pendiente: boolean;
};

export type DetalleDeResultado = {
    requisitos: {
        requisito_id: number;
        grupo: string;
        texto: string;
        cumple: boolean | null;
        observacion: string | null;
    }[];
    bonificaciones: {
        tipo: string;
        aceptada: boolean;
        observacion: string | null;
    }[];
};

/** El reclamo del postulante tal como se le muestra (FR-030, FR-031). */
export type ReclamoDelPostulante = {
    id: number;
    numero: string;
    texto: string | null;
    presentado_en: string;
    estado: 'presentado' | 'fundado' | 'infundado';
    estado_etiqueta: string;
    respuesta: string | null;
    resuelto_en: string | null;
};

export type EtapaDeMisResultados =
    | { etapa: string; etiqueta: string; publicada: false }
    | {
          etapa: string;
          etiqueta: string;
          publicada: true;
          publicacion_id: number;
          publicacion: {
              numero: number;
              publicada_en: string;
              actualizada: boolean;
          };
          resultado: string;
          resultado_etiqueta: string;
          publico: Record<string, unknown>;
          detalle: DetalleDeResultado;
          plazo: {
              inicio: string | null;
              fin: string | null;
              abierto: boolean;
          };
          puede_reclamar: boolean;
          reclamo: ReclamoDelPostulante | null;
          reclamos_anteriores: ReclamoDelPostulante[];
      };

export type PropsDeMisResultados = {
    municipalidad: { slug: string; razon_social: string };
    convocatoria: { id: number; codigo: string };
    codigo: string;
    etapas: EtapaDeMisResultados[];
    hora_servidor: string;
};

export type PropsDelAsistente = {
    convocatoria: ConvocatoriaDelAsistente;
    disponibilidad: { puede_postular: boolean; motivo: string | null };
    puestos: PuestoDelAsistente[];
    postulacion: PostulacionDelAsistente | null;
    perfil: PerfilDelAsistente;
    sustentos: SustentoDelBorrador[];
    expediente: ExpedienteEnviado | null;
    textos_legales: TextoLegalDelAsistente[];
    limites: LimitesDelExpediente;
    paso: Paso;
    aviso_cierre_minutos: number;
    hora_servidor: string;
};

/** Identificadores de la ruta para Wayfinder: `[slug, convocatoria]`. */
export type RutaDeLaConvocatoria = [
    municipalidad: string,
    convocatoria: number,
];

/** Asistente al que se vuelve tras agregar formación o experiencia (T450). */
export type RegresoAlAsistente = {
    municipalidad: string;
    convocatoria: number;
};
