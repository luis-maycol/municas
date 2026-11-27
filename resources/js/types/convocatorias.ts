/**
 * Estado de una convocatoria (App\Enums\EstadoConvocatoria).
 */
export type EstadoConvocatoria =
    | 'borrador'
    | 'publicada'
    | 'en_postulacion'
    | 'cerrada'
    | 'en_evaluacion'
    | 'finalizada'
    | 'desierta'
    | 'cancelada';

/**
 * Qué puede editar RRHH según el estado efectivo (App\Services\EstadoEfectivo). Solo orienta la
 * interfaz: la decisión la toma el servidor con la hora de la BD.
 */
export type EdicionPermitida =
    | 'libre'
    | 'con_fe_de_erratas'
    | 'solo_posteriores'
    | 'ninguna';

/**
 * Grupo de un requisito (App\Enums\GrupoRequisito).
 */
export type GrupoRequisito =
    | 'formacion'
    | 'experiencia_general'
    | 'experiencia_especifica'
    | 'cursos'
    | 'conocimientos';

export type OpcionDeGrupo = { valor: GrupoRequisito; etiqueta: string };

export type Requisito = {
    id: number;
    grupo: GrupoRequisito;
    descripcion: string;
};

export type Puesto = {
    id: number;
    cargo: string;
    unidad_organica: string;
    plazas: number;
    remuneracion_centimos: number;
    lugar_prestacion: string;
    duracion_contrato: string;
    requisitos: Requisito[];
};

/**
 * Estado guardado, efectivo (adelantado por el cronograma) y la etiqueta del efectivo.
 */
export type EstadoDeConvocatoria = {
    estado: EstadoConvocatoria;
    estado_efectivo: EstadoConvocatoria;
    estado_etiqueta: string;
};

export type ConvocatoriaDelPanel = EstadoDeConvocatoria & {
    id: number;
    codigo: string;
    objeto: string;
    version: number;
    bonificacion_discapacidad: boolean;
    bonificacion_ffaa: boolean;
    publicada_en: string | null;
    postulacion_inicio_en: string | null;
    postulacion_cierre_en: string | null;
    afectada_por_suspension: boolean;
    puestos: Puesto[];
};

/**
 * Qué ofrece la pestaña «Prórroga» según el estado efectivo (FR-023, FR-024): la prórroga en
 * postulación y la reapertura tras una suspensión. El servidor lo vuelve a decidir.
 */
export type ProrrogaDisponible = { disponible: boolean; reapertura: boolean };

export type ResumenDeConvocatoria = EstadoDeConvocatoria & {
    id: number;
    codigo: string;
    postulacion_cierre_en: string | null;
    puestos_count: number;
};

/** Las 14 fechas del cronograma como las muestra el formulario (`AAAA-MM-DDTHH:MM`, Lima). */
export type CronogramaDelFormulario = Record<string, string | null>;

export type TipoEtapaEvaluacion = 'curricular' | 'entrevista';

export type EtapaDeEvaluacion = {
    peso_porcentaje: number;
    puntaje_maximo: string;
    puntaje_minimo: string;
};

export type CargoComite =
    | 'presidente'
    | 'secretario'
    | 'vocal'
    | 'representante_area_usuaria';

export type OpcionDeCargo = { valor: CargoComite; etiqueta: string };

export type MiembroDelComite = {
    id: number;
    cargo: CargoComite;
    cargo_etiqueta: string;
    user_id: number;
    nombre: string;
    desactivado: boolean;
    resolucion_numero: string;
    resolucion_fecha: string;
};

export type PersonaDelPersonal = {
    id: number;
    nombre: string;
    rol_etiqueta: string;
};

export type DocumentoDelPanel = {
    id: number;
    tipo: string;
    tipo_etiqueta: string;
    nombre: string;
    estado: 'pendiente' | 'verificado' | 'rechazado';
    estado_etiqueta: string;
    motivo_rechazo: string | null;
    tamano_bytes: number | null;
    vigente: boolean;
};

/** Comunicado de la convocatoria en el panel (FR-025): inmutable, en orden de publicación. */
export type ComunicadoDelPanel = {
    id: number;
    tipo: string;
    tipo_etiqueta: string;
    titulo: string;
    texto: string;
    publicado_en: string;
    documento: { id: number; nombre: string } | null;
};
