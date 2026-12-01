import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import { PASOS } from '@/lib/pasos-del-asistente';
import type { Paso } from '@/lib/pasos-del-asistente';

/**
 * Indicador de pasos del asistente (FR-038, R-97): una lista ordenada con el paso actual marcado
 * con `aria-current="step"`. Los pasos que aún no se pueden abrir se muestran sin enlace.
 */
export default function IndicadorDePasos({
    actual,
    habilitado,
    hrefDe,
}: {
    actual: Paso;
    habilitado: (paso: Paso) => boolean;
    hrefDe: (paso: Paso) => string;
}) {
    const posicion = PASOS.findIndex(({ paso }) => paso === actual) + 1;

    return (
        <nav aria-label="Pasos de la postulación" className="grid gap-2">
            <p className="text-ayuda text-muted-foreground">
                Paso {posicion} de {PASOS.length}
            </p>
            <ol className="flex flex-wrap gap-2">
                {PASOS.map(({ paso, etiqueta }, indice) => {
                    const esActual = paso === actual;
                    const contenido = (
                        <>
                            <span
                                aria-hidden="true"
                                className={cn(
                                    'inline-flex size-6 items-center justify-center rounded-full text-ayuda font-semibold',
                                    esActual
                                        ? 'bg-primary-foreground text-primary'
                                        : 'bg-muted text-muted-foreground',
                                )}
                            >
                                {indice + 1}
                            </span>
                            {etiqueta}
                        </>
                    );
                    const clase = cn(
                        'inline-flex min-h-11 items-center gap-2 rounded-lg border px-3 text-celda font-medium',
                        esActual
                            ? 'border-transparent bg-primary text-primary-foreground'
                            : 'border-border bg-card text-foreground',
                    );

                    return (
                        <li key={paso}>
                            {habilitado(paso) ? (
                                <Link
                                    href={hrefDe(paso)}
                                    aria-current={esActual ? 'step' : undefined}
                                    className={cn(
                                        clase,
                                        'no-underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none',
                                        !esActual && 'hover:bg-muted',
                                    )}
                                >
                                    {contenido}
                                </Link>
                            ) : (
                                <span
                                    aria-disabled="true"
                                    className={cn(
                                        clase,
                                        'text-muted-foreground opacity-70',
                                    )}
                                >
                                    {contenido}
                                </span>
                            )}
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}
