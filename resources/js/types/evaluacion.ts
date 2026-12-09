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
    /** Reclamos de la etapa por atender (FR-033). */
    reclamos: { presentados: number; fundados_sin_publicar: number };
    /** Plazo de reclamos propuesto para los finales (`AAAA-MM-DDTHH:MM`, hora de Lima); `null` en la curricular. */
    plazo_sugerido: { inicio: string; fin: string } | null;
};

export type PropsDelPanelDeEvaluacion = {
    convocatoria: {
        id: number;
        codigo: string;
        version: number;
        estado_efectivo: EstadoConvocatoria;
        estado_etiqueta: string;
        postulacion_cierre_en: string | null;
        bonificaciones: Bonificacion[];
    };
    puestos: { id: number; cargo: string; plazas: number }[];
    etapas: EtapaDelPanel[];
    puede_concluir: boolean;
    /** Por qué todavía no se puede concluir; `null` cuando sí se puede. */
    motivo_conclusion: string | null;
    puede_declarar_desierta: boolean;
    motivo_desierta: string | null;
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
    /** Reclamo fundado que habilita corregir esta evaluación (FR-031). */
    reclamo_fundado: { id: number; numero: string } | null;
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
    reclamo_fundado: { id: number; numero: string } | null;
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
    reclamo_fundado: { id: number; numero: string } | null;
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
    /** Con la ventana cerrada, un reclamo fundado permite corregir al apto que lo presentó. */
    corregible_por_reclamo: boolean;
};

export type CondicionFinal =
    | 'ganador'
    | 'accesitario'
    | 'aprobado_no_seleccionado'
    | 'desaprobado'
    | 'no_se_presento'
    | 'no_apto';

/** Un resultado final; los puntajes van en centésimas y son nulos si no aprobó la entrevista. */
export type ResultadoFinal = {
    postulacion_id: number;
    codigo: string;
    nombres: string;
    condicion: CondicionFinal;
    condicion_etiqueta: string;
    orden_merito: number | null;
    /** Puntaje de la evaluación curricular, en centésimas (FR-014). */
    curricular: number | null;
    entrevista: number | null;
    total: number | null;
    /** Puntos de cada bonificación aplicada, por tipo. */
    bonificaciones: Partial<Record<Bonificacion, number>>;
    final: number | null;
    empatado: boolean;
    justificacion_desempate: string | null;
    /** Reclamo fundado que habilita corregir esta postulación (FR-031); `corregido` si ya se cambió tras resolverlo. */
    reclamo_fundado: { id: number; numero: string; corregido?: boolean } | null;
};

export type EmpateSinResolver = {
    puesto_id: number;
    /** Cruza el límite de ganadores o de accesitarios: impide generar el acta. */
    cruza_limite: boolean;
    postulaciones: { id: number; codigo: string }[];
    reclamo_fundado: { id: number; numero: string } | null;
};

export type PropsDeLosFinales = {
    convocatoria: {
        id: number;
        codigo: string;
        version: number;
        estado_efectivo: string;
    };
    avance: { registradas: number; total: number };
    /** Peso de cada etapa en el puntaje total, en porcentaje. */
    pesos: { curricular: number; entrevista: number };
    puestos: {
        id: number;
        cargo: string;
        plazas: number;
        desierto: boolean;
        resultados: ResultadoFinal[];
    }[];
    empates: EmpateSinResolver[];
    desierto: boolean;
    /** Cuántas entrevistas faltan, o por qué no se calcula; `null` si ya se calculó. */
    bloqueo: string | null;
    puede_desempatar: boolean;
    conclusion: { puede: boolean; motivo: string | null };
    es_rrhh: boolean;
};

/** Un reclamo en la bandeja del comité (FR-031). El texto es plano y puede venir vacío tras la retención. */
export type ReclamoDeLaBandeja = {
    id: number;
    numero: string;
    postulacion_id: number;
    codigo: string;
    nombres: string;
    texto: string | null;
    presentado_en: string;
    estado: 'presentado' | 'fundado' | 'infundado';
    estado_etiqueta: string;
    respuesta: string | null;
};

export type PropsDeLosReclamos = {
    convocatoria: { id: number; codigo: string };
    etapas: {
        etapa: string;
        etiqueta: string;
        publicaciones: {
            id: number;
            numero: number;
            publicada_en: string;
            reclamos: ReclamoDeLaBandeja[];
        }[];
    }[];
    pendientes: number;
    puede_resolver: boolean;
};
