import type { KeyboardEvent, ReactNode } from 'react';
import { useRef } from 'react';
import { cn } from '@/lib/utils';

export type Pestana = {
    id: string;
    titulo: string;
    contenido: ReactNode;
};

type Props = {
    etiqueta: string;
    pestanas: Pestana[];
    activa: string;
    alCambiar: (id: string) => void;
};

/**
 * Pestañas con el patrón de ARIA (tablist, tab, tabpanel): flechas izquierda y derecha, Inicio
 * y Fin mueven el foco y activan la pestaña; solo la activa entra en el orden de tabulación. No
 * hay componente de pestañas de shadcn instalado y no se añaden librerías (docs/design.md).
 */
export default function Pestanas({
    etiqueta,
    pestanas,
    activa,
    alCambiar,
}: Props) {
    const botones = useRef<(HTMLButtonElement | null)[]>([]);
    const indiceActivo = Math.max(
        0,
        pestanas.findIndex((pestana) => pestana.id === activa),
    );

    function mover(evento: KeyboardEvent<HTMLButtonElement>) {
        const ultimo = pestanas.length - 1;
        const destino = {
            ArrowRight: indiceActivo === ultimo ? 0 : indiceActivo + 1,
            ArrowLeft: indiceActivo === 0 ? ultimo : indiceActivo - 1,
            Home: 0,
            End: ultimo,
        }[evento.key];

        if (destino === undefined) {
            return;
        }

        evento.preventDefault();
        alCambiar(pestanas[destino].id);
        botones.current[destino]?.focus();
    }

    return (
        <div className="flex flex-col gap-6">
            <div
                role="tablist"
                aria-label={etiqueta}
                className="flex gap-1 overflow-x-auto border-b border-border"
            >
                {pestanas.map((pestana, indice) => {
                    const seleccionada = indice === indiceActivo;

                    return (
                        <button
                            key={pestana.id}
                            ref={(boton) => {
                                botones.current[indice] = boton;
                            }}
                            type="button"
                            role="tab"
                            id={`pestana-${pestana.id}`}
                            aria-selected={seleccionada}
                            aria-controls={`panel-${pestana.id}`}
                            tabIndex={seleccionada ? 0 : -1}
                            onClick={() => alCambiar(pestana.id)}
                            onKeyDown={mover}
                            className={cn(
                                '-mb-px min-h-11 border-b-2 px-4 text-etiqueta font-semibold whitespace-nowrap outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2',
                                seleccionada
                                    ? 'border-primary text-primary'
                                    : 'border-transparent text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {pestana.titulo}
                        </button>
                    );
                })}
            </div>

            {pestanas.map((pestana, indice) => (
                <div
                    key={pestana.id}
                    role="tabpanel"
                    id={`panel-${pestana.id}`}
                    aria-labelledby={`pestana-${pestana.id}`}
                    hidden={indice !== indiceActivo}
                    tabIndex={0}
                    className="outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                >
                    {indice === indiceActivo && pestana.contenido}
                </div>
            ))}
        </div>
    );
}
