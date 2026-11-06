import { useState } from 'react';
import SelectorDePeriodo from '@/components/landing/selector-de-periodo';
import TarjetaDePlan from '@/components/landing/tarjeta-de-plan';
import { Acento, TituloDeSeccion } from '@/components/landing/titular';
import { Button } from '@/components/ui/button';
import type { PeriodoDePago, PlanPublico } from '@/types';

/**
 * Sección de planes (FR-007, FR-012, US2 escenario 7): planes visibles de la BD con el
 * selector de periodo (anual por defecto), la marca de precios referenciales si la
 * configuración está activa y, sin planes, una invitación a solicitar una demo.
 */
export default function SeccionPlanes({
    planes,
    preciosReferenciales,
    conDemo,
}: {
    planes: PlanPublico[];
    preciosReferenciales: boolean;
    conDemo: boolean;
}) {
    const [periodo, setPeriodo] = useState<PeriodoDePago>('anual');

    return (
        <section
            id="planes"
            aria-labelledby="titulo-planes"
            className="mx-auto max-w-[1080px] scroll-mt-24 px-4 py-16 sm:px-6 sm:py-20"
        >
            <header className="mx-auto max-w-[760px] text-center">
                <TituloDeSeccion id="titulo-planes">
                    Planes <Acento>a la medida</Acento> de tu municipalidad
                </TituloDeSeccion>
                <p className="mx-auto mt-4 max-w-[60ch] text-cuerpo text-muted-foreground">
                    Todos incluyen el portal, la postulación en línea, la
                    evaluación, la auditoría y el soporte. Cambian los límites
                    de uso.
                </p>
                {preciosReferenciales && planes.length > 0 && (
                    <p className="mx-auto mt-4 w-fit rounded-full bg-warning-soft px-3 py-1 text-ayuda font-semibold text-warning">
                        Precios referenciales
                    </p>
                )}
            </header>

            {planes.length === 0 ? (
                <div className="mx-auto mt-10 flex max-w-[560px] flex-col items-center gap-4 rounded-[22px] bg-card p-8 text-center">
                    <p className="text-cuerpo">
                        {conDemo
                            ? 'Estamos preparando los planes. Solicita una demo y te contamos cuál conviene a tu municipalidad.'
                            : 'Estamos preparando los planes de MuniCAS para las municipalidades.'}
                    </p>
                    {conDemo && (
                        <Button asChild className="h-11 rounded-full px-6">
                            <a href="#demo">Solicitar demo</a>
                        </Button>
                    )}
                </div>
            ) : (
                <>
                    <div className="mt-8">
                        <SelectorDePeriodo
                            periodo={periodo}
                            onCambiar={setPeriodo}
                        />
                    </div>

                    <div className="mt-8 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                        {planes.map((plan) => (
                            <TarjetaDePlan
                                key={plan.id}
                                plan={plan}
                                periodo={periodo}
                                conDemo={conDemo}
                            />
                        ))}
                    </div>

                    <p className="mx-auto mt-8 max-w-[64ch] text-center text-ayuda text-muted-foreground">
                        El monto anual de cualquier plan está por debajo de 8
                        UIT, por lo que puede contratarse como{' '}
                        <strong className="font-semibold text-foreground">
                            contratación menor
                        </strong>{' '}
                        con una orden de servicio. Si tu municipalidad crece, el
                        cambio de plan se solicita desde el panel.
                    </p>
                </>
            )}
        </section>
    );
}
