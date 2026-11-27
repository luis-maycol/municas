import { finDePlazo, formatearFechaHoraLarga } from '@/lib/fecha';
import type { EtapaDelCronograma } from '@/types/portal';

/**
 * Las ocho etapas del cronograma en hora de Lima (FR-007, FR-010). Los fines de plazo se leen
 * «hasta las HH:MM:59» (R-63); las publicaciones de resultados son un solo instante.
 */
export default function Cronograma({
    etapas,
}: {
    etapas: EtapaDelCronograma[];
}) {
    return (
        <ol className="grid gap-3">
            {etapas.map((etapa, indice) => (
                <li key={etapa.etapa} className="flex gap-3">
                    <span
                        aria-hidden="true"
                        className="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary-soft text-ayuda font-semibold text-primary"
                    >
                        {indice + 1}
                    </span>
                    <div className="min-w-0">
                        <p className="text-etiqueta font-semibold">
                            {etapa.etiqueta}
                        </p>
                        <p className="text-ayuda text-muted-foreground">
                            {textoDeLaEtapa(etapa)}
                        </p>
                    </div>
                </li>
            ))}
        </ol>
    );
}

function textoDeLaEtapa(etapa: EtapaDelCronograma): string {
    if (etapa.inicio_en === null) {
        return 'Fecha por definir';
    }

    if (etapa.fin_en === null) {
        return formatearFechaHoraLarga(etapa.inicio_en);
    }

    return `Desde el ${formatearFechaHoraLarga(etapa.inicio_en)} · ${finDePlazo(etapa.fin_en)}`;
}
