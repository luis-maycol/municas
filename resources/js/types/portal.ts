import type { EstadoConvocatoria, GrupoRequisito } from '@/types/convocatorias';

/*
 * Props del portal público (contracts/rutas-http.md, App\Services\CatalogoDeConvocatorias). Solo
 * campos públicos: ni el comité, ni la versión, ni las claves de almacenamiento (R-70). Las
 * fechas llegan en UTC ISO 8601 y se muestran en hora de Lima.
 */

export type EstadoDeMunicipalidad = 'activa' | 'suspendida' | 'de_baja';

export type MunicipalidadPublica = {
    slug: string;
    razon_social: string;
    logo_url: string | null;
    estado: EstadoDeMunicipalidad;
    estado_etiqueta: string;
};

export type ProvinciaPublica = { codigo: string; nombre: string };

/**
 * Prop del asistente virtual (feature 007, R-128): `url` nula o vacía apaga el botón; la
 * municipalidad y la convocatoria son las de la página, para filtrar el contexto.
 */
export type AsistenteDelPortal = {
    url: string | null;
    municipalidad: string | null;
    convocatoria: number | null;
};

export type TarjetaDeConvocatoria = {
    id: number;
    codigo: string;
    municipalidad: MunicipalidadPublica;
    provincia: ProvinciaPublica | null;
    cargos: string[];
    estado_efectivo: EstadoConvocatoria;
    estado_etiqueta: string;
    postulacion_inicio_en: string | null;
    postulacion_cierre_en: string | null;
};

export type PaginaDeConvocatorias = {
    data: TarjetaDeConvocatoria[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

export type FiltrosDelPortal = {
    municipalidad: string | null;
    provincia: string | null;
    estado: EstadoConvocatoria | null;
    cargo: string | null;
};

export type OpcionesDelPortal = {
    municipalidades: Array<{ slug: string; razon_social: string }>;
    provincias: ProvinciaPublica[];
    estados: Array<{ valor: EstadoConvocatoria; etiqueta: string }>;
};

export type EtapaDelCronograma = {
    etapa: string;
    etiqueta: string;
    inicio_en: string | null;
    /** Nulo en las publicaciones de resultados, que son un solo instante. */
    fin_en: string | null;
};

export type GrupoDeRequisitos = {
    grupo: GrupoRequisito;
    etiqueta: string;
    items: Array<{ id: number; descripcion: string }>;
};

export type PuestoPublico = {
    id: number;
    cargo: string;
    unidad_organica: string;
    plazas: number;
    remuneracion_centimos: number;
    lugar_prestacion: string;
    duracion_contrato: string;
    requisitos: GrupoDeRequisitos[];
};

export type AdjuntoPublico = {
    id: number;
    nombre: string;
    tamano_bytes: number | null;
    url: string;
};

export type DocumentoPublico = AdjuntoPublico & {
    tipo: string;
    tipo_etiqueta: string;
};

export type ComunicadoPublico = {
    id: number;
    tipo: string;
    tipo_etiqueta: string;
    titulo: string;
    texto: string;
    publicado_en: string;
    documento: AdjuntoPublico | null;
};

export type DetalleDeConvocatoria = {
    id: number;
    codigo: string;
    objeto: string;
    estado_efectivo: EstadoConvocatoria;
    estado_etiqueta: string;
    publicada_en: string | null;
    postulacion_inicio_en: string | null;
    postulacion_cierre_en: string | null;
    municipalidad: MunicipalidadPublica;
    provincia: ProvinciaPublica | null;
    bonificaciones: { discapacidad: boolean; ffaa: boolean };
    cronograma: EtapaDelCronograma[];
    puestos: PuestoPublico[];
    comunicados: ComunicadoPublico[];
    documentos: DocumentoPublico[];
    /** La convocatoria ya publicó resultados de alguna etapa (FR-025). */
    tiene_resultados: boolean;
};

/** Props de `portal/resultados` (contracts/rutas-http.md de la 006, FR-025, FR-026). */
export type EtapaPublicada = {
    etapa: 'curricular' | 'entrevista' | 'finales';
    etiqueta: string;
    /** Número de la publicación vigente: 1 es la original. */
    numero: number;
    /** Fecha de la publicación original, en UTC. */
    publicada_en: string;
    /** Fecha de la última publicación, solo si hubo una nueva (FR-032). */
    actualizada_en: string | null;
    plazo_reclamos: { inicio: string | null; fin: string | null };
};

export type PuestoConResultados = {
    id: number;
    cargo: string;
    plazas: number;
    total: number;
    desierto: boolean;
};

export type ResultadoPublico = {
    codigo: string;
    nombres: string | null;
    dni_parcial: string;
    resultado: string;
    resultado_etiqueta: string;
    publico: Record<string, unknown>;
    orden_merito: number | null;
};

export type PaginaDeResultados = {
    data: ResultadoPublico[];
    pagina: number;
    ultima_pagina: number;
    total: number;
    por_pagina: number;
};

export type PropsDeResultadosPublicos = {
    municipalidad: Pick<
        MunicipalidadPublica,
        'slug' | 'razon_social' | 'logo_url'
    >;
    convocatoria: { id: number; codigo: string };
    etapas: EtapaPublicada[];
    etapa_actual: EtapaPublicada['etapa'];
    puestos: PuestoConResultados[];
    puesto_actual: number | null;
    resultados: PaginaDeResultados | null;
    /** Pesos de cada etapa en el puntaje total (solo en los finales). */
    pesos?: { curricular: number; entrevista: number } | null;
};
