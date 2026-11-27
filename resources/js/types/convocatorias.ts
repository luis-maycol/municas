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
    puestos: Puesto[];
};

export type ResumenDeConvocatoria = EstadoDeConvocatoria & {
    id: number;
    codigo: string;
    postulacion_cierre_en: string | null;
    puestos_count: number;
};
