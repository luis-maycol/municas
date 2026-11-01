import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import type { PeriodoDePago } from '@/types';

export const PERIODOS: {
    valor: PeriodoDePago;
    etiqueta: string;
    anuncio: string;
}[] = [
    { valor: 'mensual', etiqueta: 'Mensual', anuncio: 'Precios por mes' },
    {
        valor: 'trimestral',
        etiqueta: 'Trimestral',
        anuncio: 'Precios por trimestre',
    },
    { valor: 'anual', etiqueta: 'Anual', anuncio: 'Precios por año' },
];

/**
 * Selector de periodo de la sección de planes (FR-012, R-28): un ToggleGroup de una sola
 * opción que no se puede dejar vacío; anuncia la opción elegida a los lectores de pantalla.
 */
export default function SelectorDePeriodo({
    periodo,
    onCambiar,
}: {
    periodo: PeriodoDePago;
    onCambiar: (periodo: PeriodoDePago) => void;
}) {
    const elegido = PERIODOS.find((opcion) => opcion.valor === periodo);

    return (
        <div className="flex flex-col items-center">
            <ToggleGroup
                type="single"
                value={periodo}
                onValueChange={(valor) => {
                    if (valor !== '') {
                        onCambiar(valor as PeriodoDePago);
                    }
                }}
                aria-label="Periodo de pago"
                className="grid w-full max-w-[26rem] grid-cols-3 gap-1 rounded-full border border-border bg-card p-1"
            >
                {PERIODOS.map((opcion) => (
                    <ToggleGroupItem
                        key={opcion.valor}
                        value={opcion.valor}
                        className="h-11 min-w-0 rounded-full px-2 font-semibold text-muted-foreground first:rounded-full last:rounded-full hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 data-[state=on]:bg-primary data-[state=on]:text-primary-foreground"
                    >
                        {opcion.etiqueta}
                    </ToggleGroupItem>
                ))}
            </ToggleGroup>

            <p className="sr-only" aria-live="polite">
                {elegido?.anuncio}
            </p>
        </div>
    );
}
