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
};
