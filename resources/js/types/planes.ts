/**
 * Periodo de pago de un plan (App\Enums\PeriodoContratado).
 */
export type PeriodoDePago = 'mensual' | 'trimestral' | 'anual';

/**
 * Precio público de un periodo: céntimos con IGV incluido y ahorro frente a pagar mes a mes
 * (nulo en mensual o si no hay ahorro real; FR-012a).
 */
export type PrecioPublico = {
    centimos: number;
    ahorro_porcentaje: number | null;
};

/**
 * Plan visible tal como lo arma App\Services\CatalogoDePlanes para la landing y «Mi plan».
 */
export type PlanPublico = {
    id: number;
    nombre: string;
    descripcion: string;
    recomendado: boolean;
    max_usuarios: number;
    max_convocatorias_activas: number;
    max_almacenamiento_mb: number;
    precios: Record<PeriodoDePago, PrecioPublico>;
};
