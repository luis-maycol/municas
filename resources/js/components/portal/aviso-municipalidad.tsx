import { TriangleAlert } from 'lucide-react';
import type { MunicipalidadPublica } from '@/types/portal';

const TEXTOS = {
    suspendida:
        'Esta municipalidad está suspendida en MuniCAS. Sus convocatorias siguen publicadas, pero por ahora no recibe postulaciones nuevas.',
    de_baja:
        'Esta municipalidad ya no usa MuniCAS. Sus convocatorias quedan publicadas solo como consulta.',
} as const;

/**
 * Aviso de municipalidad suspendida o de baja (US3-6; FR-004a y FR-004c de la 001). Nada si la
 * municipalidad está activa.
 */
export default function AvisoMunicipalidad({
    municipalidad,
    compacto = false,
}: {
    municipalidad: MunicipalidadPublica;
    compacto?: boolean;
}) {
    if (municipalidad.estado === 'activa') {
        return null;
    }

    if (compacto) {
        return (
            <p className="flex items-center gap-1.5 text-ayuda font-semibold text-warning">
                <TriangleAlert aria-hidden="true" className="size-4 shrink-0" />
                Municipalidad {municipalidad.estado_etiqueta.toLowerCase()}
            </p>
        );
    }

    return (
        <p
            role="note"
            className="flex gap-2 rounded-lg border border-warning bg-warning-soft p-4 text-ayuda text-warning"
        >
            <TriangleAlert
                aria-hidden="true"
                className="mt-0.5 size-4 shrink-0"
            />
            <span>{TEXTOS[municipalidad.estado]}</span>
        </p>
    );
}
