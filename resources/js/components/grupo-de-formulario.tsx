import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** Ancho de los formularios del panel: hasta 880 px. */
export const CLASE_FORMULARIO_DEL_PANEL = 'grid w-full max-w-[880px] gap-6';

/** Pares cortos (RUC y ubigeo, plan y periodo…): dos columnas desde md. */
export const CLASE_DOS_COLUMNAS = 'grid items-start gap-6 md:grid-cols-2';

/**
 * Tres campos hermanos (precios, límites) en tres columnas desde md. Cada campo usa
 * `CLASE_CAMPO_EN_SUBGRID`: comparten filas, así los campos quedan alineados aunque una
 * etiqueta ocupe dos líneas.
 */
export const CLASE_TRES_COLUMNAS =
    'grid gap-6 md:grid-cols-3 md:gap-x-6 md:gap-y-2';

export const CLASE_CAMPO_EN_SUBGRID =
    'grid gap-2 md:row-span-4 md:grid-rows-subgrid';

type Props = {
    titulo: string;
    /** Ayuda del grupo, bajo el título; su `id` permite enlazarla con `aria-describedby`. */
    descripcion?: ReactNode;
    idDescripcion?: string;
    className?: string;
    children: ReactNode;
};

/**
 * Tarjeta de un grupo de campos (docs/design.md: superficie blanca, borde `line`, radio 12 px,
 * padding 24–32 px). El `fieldset` con su `legend` anuncia el grupo a los lectores de pantalla.
 */
export default function GrupoDeFormulario({
    titulo,
    descripcion,
    idDescripcion,
    className,
    children,
}: Props) {
    return (
        <div className="rounded-xl border border-border bg-card p-6 md:p-8">
            <fieldset className={cn('grid min-w-0 gap-6', className)}>
                <legend className="mb-4 text-titulo-tarjeta font-semibold">
                    {titulo}
                </legend>
                {descripcion && (
                    <p
                        id={idDescripcion}
                        className="text-ayuda text-muted-foreground"
                    >
                        {descripcion}
                    </p>
                )}
                {children}
            </fieldset>
        </div>
    );
}

/**
 * Botones al final del formulario, alineados a la derecha (la acción principal a la
 * derecha). En celular ocupan todo el ancho y la acción principal queda arriba.
 */
export function PieDeFormulario({ children }: { children: ReactNode }) {
    return (
        <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end [&>*]:w-full sm:[&>*]:w-auto">
            {children}
        </div>
    );
}
