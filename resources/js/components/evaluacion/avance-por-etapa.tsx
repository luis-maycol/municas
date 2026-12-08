import type { AvanceDeLaEtapa } from '@/types/evaluacion';

/** «12 de 30 evaluadas». */
export function textoDeAvance(evaluadas: number, total: number): string {
    return `${evaluadas} de ${total} ${total === 1 ? 'evaluada' : 'evaluadas'}`;
}

/**
 * Avance de una etapa (FR-002, R-116): barra con su valor en texto y el detalle por puesto. El
 * color no es lo único que informa: el número siempre está escrito.
 */
export default function AvancePorEtapa({
    titulo,
    avance,
}: {
    titulo: string;
    avance: AvanceDeLaEtapa;
}) {
    const porcentaje =
        avance.total === 0
            ? 0
            : Math.round((avance.evaluadas / avance.total) * 100);

    return (
        <div className="grid gap-3">
            <p className="font-semibold">
                {textoDeAvance(avance.evaluadas, avance.total)}
            </p>
            <div
                role="progressbar"
                aria-label={`Avance de ${titulo}`}
                aria-valuemin={0}
                aria-valuemax={avance.total}
                aria-valuenow={avance.evaluadas}
                aria-valuetext={textoDeAvance(avance.evaluadas, avance.total)}
                className="h-2 w-full overflow-hidden rounded-full bg-muted"
            >
                <div
                    className="h-full bg-primary"
                    style={{ width: `${porcentaje}%` }}
                />
            </div>
            <ul className="grid gap-1 text-ayuda">
                {avance.por_puesto.map((puesto) => (
                    <li
                        key={puesto.puesto_id}
                        className="flex justify-between gap-4"
                    >
                        <span className="min-w-0 break-words">
                            {puesto.cargo}
                        </span>
                        <span>
                            {textoDeAvance(puesto.evaluadas, puesto.total)}
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}
