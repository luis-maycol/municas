import type { EstadoConvocatoria } from '@/types/convocatorias';
import type { Bonificacion, ExpedienteDeSeleccion } from '@/types/seleccion';

/** Props de las páginas `seleccion/evaluacion/*` (contracts/rutas-http.md de la 006). */

export type EstadoCurricular = 'sin_evaluar' | 'en_curso' | 'apta' | 'no_apta';

export type ValorDeMarca = {
    /** `null`: todavía sin marcar. */
    cumple: boolean | null;
    observacion: string;
};

export type RequisitoParaEvaluar = ExpedienteDeSeleccion['requisitos'][number];

export type AvanceDeLaEtapa = {
    total: number;
    evaluadas: number;
    por_puesto: {
        puesto_id: number;
        cargo: string;
        total: number;
        evaluadas: number;
    }[];
};

export type EtapaDelPanel = {
    etapa: 'curricular' | 'entrevista' | 'finales';
    etiqueta: string;
    avance: AvanceDeLaEtapa;
    ventana: {
        inicio: string | null;
        fin: string | null;
        abierta: boolean;
        motivo: string | null;
    };
    puede: {
        evaluar: boolean;
        generar_acta: boolean;
        subir_escaneo: boolean;
        publicar: boolean;
    };
    /** Por qué no se puede dar cada paso; `null` cuando sí se puede. */
    motivos: {
        generar_acta: string | null;
        subir_escaneo: string | null;
        publicar: string | null;
    };
    acta: {
        id: number;
        numero: number;
        vigente: boolean;
        pdf_listo: boolean;
        escaneo: {
            id: number;
            estado: string;
            sha256: string | null;
            motivo: string | null;
        } | null;
    } | null;
    publicacion_vigente: {
        numero: number;
        publicada_en: string;
        reclamos_inicio_en: string | null;
        reclamos_fin_en: string | null;
    } | null;
};

export type PropsDelPanelDeEvaluacion = {
    convocatoria: {
        id: number;
        codigo: string;
        estado_efectivo: EstadoConvocatoria;
        estado_etiqueta: string;
        postulacion_cierre_en: string | null;
        bonificaciones: Bonificacion[];
    };
    puestos: { id: number; cargo: string; plazas: number }[];
    etapas: EtapaDelPanel[];
    hora_servidor: string;
    es_comite: boolean;
    es_rrhh: boolean;
    acta_max_bytes: number;
};

export type FilaCurricular = {
    id: number;
    codigo: string;
    nombres: string;
    puesto: string;
    estado_curricular: EstadoCurricular;
    estado_etiqueta: string;
    marcas_hechas: number;
    marcas_total: number;
};

export type PropsDeLaListaCurricular = {
    convocatoria: { id: number; codigo: string; estado_efectivo: string };
    puestos: { id: number; cargo: string }[];
    avance: { evaluadas: number; total: number };
    postulaciones: {
        data: FilaCurricular[];
        total: number;
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filtros: {
        puesto: number | null;
        estado: EstadoCurricular | null;
        buscar: string;
    };
};

export type EvaluacionGuardada = {
    version: number;
    estado_curricular: EstadoCurricular;
    marcas: Record<string, { cumple: boolean; observacion: string | null }>;
    bonificaciones: Partial<
        Record<Bonificacion, { aceptada: boolean; observacion: string | null }>
    >;
};

export type PropsDeLaEvaluacionDeUnaPostulacion = {
    convocatoria: { id: number; codigo: string };
    postulacion: { id: number; codigo: string };
    expediente: ExpedienteDeSeleccion;
    evaluacion: EvaluacionGuardada | null;
    bonificaciones_activas: Bonificacion[];
    reclamo_fundado: unknown;
    anterior: number | null;
    siguiente: number | null;
    puede_evaluar: boolean;
};

export type EstadoDeEntrevista =
    | 'pendiente'
    | 'aprobada'
    | 'desaprobada'
    | 'no_se_presento';

export type AptoParaEntrevista = {
    id: number;
    codigo: string;
    nombres: string;
    version: number;
    estado_entrevista: EstadoDeEntrevista;
    estado_etiqueta: string;
    /** Centésimas por criterio; nulo mientras no se registra. */
    criterios: Record<
        'experiencia' | 'conocimiento' | 'cultura' | 'razonamiento',
        number | null
    >;
    suma: number | null;
};

export type PropsDeLaEntrevista = {
    convocatoria: { id: number; codigo: string; estado_efectivo: string };
    /** Máximo y mínimo aprobatorio de la entrevista, en centésimas. */
    maximo: number;
    minimo: number;
    maximos: Record<
        'experiencia' | 'conocimiento' | 'cultura' | 'razonamiento',
        number
    >;
    avance: { registradas: number; total: number };
    puestos: { id: number; cargo: string; aptos: AptoParaEntrevista[] }[];
    bloqueo: string | null;
    puede_evaluar: boolean;
};
