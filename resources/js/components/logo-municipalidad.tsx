import { useEffect, useRef, useState } from 'react';
import { cn } from '@/lib/utils';

const PALABRAS_NO_SIGNIFICATIVAS = new Set([
    'a',
    'de',
    'del',
    'el',
    'la',
    'las',
    'los',
    'y',
    'e',
    'en',
]);

/**
 * Iniciales de las palabras significativas de la razón social (hasta 3),
 * sin artículos ni preposiciones: «Municipalidad Distrital de Socos» → «MDS».
 */
export function inicialesDeRazonSocial(razonSocial: string): string {
    return razonSocial
        .split(/\s+/)
        .filter(
            (palabra) =>
                palabra !== '' &&
                !PALABRAS_NO_SIGNIFICATIVAS.has(palabra.toLowerCase()),
        )
        .slice(0, 3)
        .map((palabra) => palabra.charAt(0).toUpperCase())
        .join('');
}

type Props = {
    razonSocial: string;
    src?: string | null;
    className?: string;
    /** `lazy` en listados largos (R-80); el tamaño fijo evita saltos al cargar. */
    loading?: 'lazy' | 'eager';
    width?: number;
    height?: number;
};

function LogoConImagen({
    razonSocial,
    src,
    className,
    loading,
    width,
    height,
}: Props) {
    const [fallo, setFallo] = useState(false);
    const imagen = useRef<HTMLImageElement>(null);

    // Con SSR, el error de carga puede ocurrir antes de la hidratación y el
    // onError se pierde: se revisa el estado de la imagen ya montada.
    useEffect(() => {
        const elemento = imagen.current;

        if (elemento?.complete && elemento.naturalWidth === 0) {
            setFallo(true);
        }
    }, []);

    if (!src || fallo) {
        return (
            <span
                role="img"
                aria-label={`Logo no disponible de ${razonSocial}`}
                className={cn(
                    'inline-flex size-10 shrink-0 items-center justify-center rounded-lg border border-border bg-muted text-ayuda font-semibold text-muted-foreground',
                    className,
                )}
            >
                <span aria-hidden="true">
                    {inicialesDeRazonSocial(razonSocial)}
                </span>
                <span className="sr-only">
                    No se pudo mostrar el logo; se muestran las iniciales.
                </span>
            </span>
        );
    }

    return (
        <img
            ref={imagen}
            src={src}
            alt={razonSocial}
            loading={loading}
            width={width}
            height={height}
            onError={() => setFallo(true)}
            className={cn(
                'size-10 shrink-0 rounded-lg border border-border bg-card object-contain',
                className,
            )}
        />
    );
}

export default function LogoMunicipalidad(props: Props) {
    // La clave reinicia el estado de error cuando cambia la imagen.
    return <LogoConImagen key={props.src ?? 'sin-logo'} {...props} />;
}
