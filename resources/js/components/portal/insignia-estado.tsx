import { cn } from '@/lib/utils';
import type { EstadoConvocatoria } from '@/types/convocatorias';

/*
 * Colores por estado con los tokens existentes (docs/design.md, R-80): el acento solo para «En
 * postulación», la acción del ciudadano; los semánticos solo para estados que lo son (desierta,
 * cancelada). Todo con texto: el color nunca es el único portador del significado.
 */
const TONOS: Record<EstadoConvocatoria, string> = {
    borrador: 'border-border bg-card text-muted-foreground',
    publicada: 'border-transparent bg-primary-soft text-primary',
    en_postulacion: 'border-transparent bg-primary text-primary-foreground',
    cerrada: 'border-input bg-muted text-foreground',
    en_evaluacion: 'border-input bg-muted text-foreground',
    finalizada: 'border-border bg-card text-foreground',
    desierta: 'border-transparent bg-warning-soft text-warning',
    cancelada: 'border-transparent bg-danger-soft text-danger',
};

/**
 * Insignia del estado efectivo de una convocatoria: píldora de 24 px con texto (docs/design.md).
 */
export default function InsigniaEstado({
    estado,
    etiqueta,
    className,
}: {
    estado: EstadoConvocatoria;
    etiqueta: string;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex h-6 shrink-0 items-center rounded-full border px-2.5 text-ayuda font-semibold whitespace-nowrap',
                TONOS[estado],
                className,
            )}
        >
            {etiqueta}
        </span>
    );
}
