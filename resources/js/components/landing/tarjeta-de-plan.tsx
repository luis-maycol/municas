import { Check } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { formatearSolesCorto } from '@/lib/moneda';
import { cn } from '@/lib/utils';
import type { PeriodoDePago, PlanPublico } from '@/types';

const SUFIJOS: Record<PeriodoDePago, string> = {
    mensual: 'al mes',
    trimestral: 'por trimestre',
    anual: 'al año',
};

/**
 * Almacenamiento legible: «1 GB» si son gigabytes exactos; si no, en MB.
 */
export function formatearAlmacenamiento(megas: number): string {
    return megas % 1024 === 0 ? `${megas / 1024} GB` : `${megas} MB`;
}

/**
 * Tarjeta de un plan en la landing (FR-012, FR-012a, FR-001b): precio del periodo elegido
 * (de la BD, con formatearSolesCorto), «incluye IGV», ahorro calculado solo si existe y los
 * límites de uso. El recomendado se destaca con fondo verde y una insignia dorada con el texto «Recomendado».
 */
export default function TarjetaDePlan({
    plan,
    periodo,
    conDemo = true,
    tratoNeutro = false,
}: {
    plan: PlanPublico;
    periodo: PeriodoDePago;
    conDemo?: boolean;
    /** En el panel («Mi plan») el ahorro se dice sin tutear (FR-038). */
    tratoNeutro?: boolean;
}) {
    const precio = plan.precios[periodo];
    const destacado = plan.recomendado;
    const suave = destacado ? 'text-primary-soft' : 'text-muted-foreground';

    return (
        <article
            aria-labelledby={`plan-${plan.id}`}
            className={cn(
                'flex flex-col gap-4 rounded-[22px] p-7',
                destacado
                    ? 'bg-primary text-primary-foreground'
                    : 'border border-border bg-card text-foreground',
            )}
        >
            <header className="flex flex-wrap items-start justify-between gap-2">
                <h3
                    id={`plan-${plan.id}`}
                    className="text-titulo-pagina font-extrabold tracking-[-0.02em]"
                >
                    {plan.nombre}
                </h3>
                {destacado && (
                    <span className="rounded-full bg-logo-dorado px-3 py-1 text-ayuda font-semibold text-foreground">
                        Recomendado
                    </span>
                )}
            </header>

            <p className={cn('text-cuerpo', suave)}>{plan.descripcion}</p>

            <div>
                <p className="flex flex-wrap items-baseline gap-x-2">
                    <span className="text-[2.5rem] leading-none font-extrabold tracking-[-0.03em]">
                        {formatearSolesCorto(precio.centimos)}
                    </span>
                    <span className={cn('text-cuerpo', suave)}>
                        {SUFIJOS[periodo]}
                    </span>
                </p>
                <p className={cn('mt-1 text-ayuda', suave)}>incluye IGV</p>
                {precio.ahorro_porcentaje !== null && (
                    <p className="mt-2 text-ayuda font-semibold">
                        {tratoNeutro ? 'Ahorro de' : 'Ahorras'}{' '}
                        {precio.ahorro_porcentaje} % frente al pago mensual
                    </p>
                )}
            </div>

            <ul
                className={cn(
                    'flex flex-col gap-2 border-t pt-4 text-cuerpo',
                    destacado ? 'border-primary-soft/30' : 'border-border',
                )}
            >
                {[
                    `Hasta ${plan.max_usuarios} usuarios de personal`,
                    `Hasta ${plan.max_convocatorias_activas} convocatorias activas`,
                    `${formatearAlmacenamiento(plan.max_almacenamiento_mb)} para expedientes`,
                    'Auditoría, doble factor y soporte',
                ].map((limite) => (
                    <li key={limite} className="flex items-start gap-2">
                        <Check
                            aria-hidden="true"
                            className="mt-1 size-4 shrink-0"
                        />
                        {limite}
                    </li>
                ))}
            </ul>

            {conDemo && (
                <Button
                    asChild
                    variant={destacado ? 'outline' : 'default'}
                    className={cn(
                        'mt-auto h-11 rounded-full',
                        destacado &&
                            'border-transparent bg-card text-foreground hover:bg-muted',
                    )}
                >
                    <a href="#demo">
                        Solicitar este plan
                        <span className="sr-only">: {plan.nombre}</span>
                    </a>
                </Button>
            )}
        </article>
    );
}
