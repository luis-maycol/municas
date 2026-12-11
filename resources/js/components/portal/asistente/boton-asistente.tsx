import { MessageCircleQuestion } from 'lucide-react';
import { Component, lazy, Suspense, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { useSyncExternalStore } from 'react';
import type { AsistenteDelPortal } from '@/types/portal';

/** El panel se descarga recién al primer clic (FR-026, SC-008). */
const PanelAsistente = lazy(
    () => import('@/components/portal/asistente/panel-asistente'),
);

const sinSuscripcion = () => () => {};

/**
 * Si el panel no se puede cargar (conexión lenta o caída), la página sigue igual y solo se
 * avisa junto al botón (FR-025, SC-007).
 */
class LimiteDelAsistente extends Component<
    { children: ReactNode },
    { fallo: boolean }
> {
    state = { fallo: false };

    static getDerivedStateFromError() {
        return { fallo: true };
    }

    render() {
        if (this.state.fallo) {
            return (
                <p
                    role="alert"
                    className="fixed right-4 bottom-20 z-40 max-w-xs rounded-lg border border-border bg-background p-3 text-ayuda shadow-lg"
                >
                    El asistente no está disponible en este momento. Revisa la
                    convocatoria o vuelve a intentarlo más tarde.
                </p>
            );
        }

        return this.props.children;
    }
}

/**
 * Botón flotante del asistente virtual del portal (FR-015, FR-026, R-128). Con la URL vacía no
 * pinta nada; con URL, solo en el navegador (nunca en el HTML del SSR, sin desajuste de
 * hidratación) y abajo a la derecha. Al cerrar el panel, el foco vuelve aquí.
 */
export default function BotonAsistente({
    asistente,
}: {
    asistente: AsistenteDelPortal;
}) {
    const enElNavegador = useSyncExternalStore(
        sinSuscripcion,
        () => true,
        () => false,
    );
    const [abierto, setAbierto] = useState(false);
    const [usado, setUsado] = useState(false);
    const boton = useRef<HTMLButtonElement>(null);
    const url = asistente.url;

    if (!url || !enElNavegador) {
        return null;
    }

    return (
        <>
            <button
                ref={boton}
                type="button"
                aria-label="Abrir el asistente virtual"
                aria-haspopup="dialog"
                aria-expanded={abierto}
                onClick={() => {
                    setUsado(true);
                    setAbierto(true);
                }}
                className="fixed right-4 bottom-4 z-40 inline-flex min-h-12 items-center gap-2 rounded-full bg-primary px-4 text-etiqueta font-semibold text-primary-foreground shadow-lg transition-colors hover:bg-primary-hover focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
            >
                <MessageCircleQuestion aria-hidden="true" className="size-5" />
                <span className="hidden sm:inline">Asistente virtual</span>
            </button>

            {usado && (
                <LimiteDelAsistente>
                    <Suspense fallback={null}>
                        <PanelAsistente
                            asistente={{ ...asistente, url }}
                            abierto={abierto}
                            alCambiar={setAbierto}
                            alCerrar={() => boton.current?.focus()}
                        />
                    </Suspense>
                </LimiteDelAsistente>
            )}
        </>
    );
}
