import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * Palabra de acento en Instrument Serif cursiva (docs/design.md): una o dos por título,
 * nunca en párrafos ni botones. La fuente solo se carga en las páginas públicas.
 */
export function Acento({ children }: { children: ReactNode }) {
    return (
        <span className="font-acento font-normal tracking-normal italic">
            {children}
        </span>
    );
}

/**
 * Titular de la landing: 56–68 px desde tableta, peso 800 e interletrado −0,03 em; es el
 * único `h1` de la página.
 */
export default function Titular({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    return (
        <h1
            className={cn(
                'text-titular font-extrabold tracking-[-0.03em] text-balance text-foreground',
                className,
            )}
        >
            {children}
        </h1>
    );
}

/**
 * Título de sección de la landing (`h2`), con el mismo peso y una palabra de acento.
 */
export function TituloDeSeccion({
    id,
    children,
    className,
}: {
    id?: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <h2
            id={id}
            className={cn(
                'text-titulo-seccion font-extrabold tracking-[-0.03em] text-balance',
                className,
            )}
        >
            {children}
        </h2>
    );
}
