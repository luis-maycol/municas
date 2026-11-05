import type { InertiaLinkProps } from '@inertiajs/react';
import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { extendTailwindMerge } from 'tailwind-merge';

/**
 * Tamaños de la escala tipográfica (resources/css/app.css, `--text-*`). Se registran para que
 * `cn()` no confunda `text-ayuda` con un color y descarte `text-muted-foreground`.
 */
const twMerge = extendTailwindMerge({
    extend: {
        theme: {
            text: [
                'titulo-pagina',
                'titulo-tarjeta',
                'cuerpo',
                'menu',
                'celda',
                'etiqueta',
                'ayuda',
                'titular',
                'titulo-seccion',
                'saludo',
            ],
        },
    },
});

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function toUrl(url: NonNullable<InertiaLinkProps['href']>): string {
    return typeof url === 'string' ? url : url.url;
}
